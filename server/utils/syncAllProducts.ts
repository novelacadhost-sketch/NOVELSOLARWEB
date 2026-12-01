import { logger } from './logger'
import { getSupabaseAdminClient } from './supabaseAdmin'
import { normalizeBitrixProduct, type BitrixProduct } from './normalizeBitrixProduct'
import { getSectionMap } from './bitrixSections'
import {
  mirrorPrimaryImage,
  mirrorGalleryImages,
  isProxiedBitrixImage,
  discoverProductsWithImages,
} from './bitrixProductImages'
import { fetchAllCatalogStock, mirrorQuantity } from './catalogStock'

export interface ProductSyncResult {
  synced: number
  deleted: number
  /** Absent when the image step could not run at all. */
  images?: MirrorReport
  stock: StockReport
}

export interface StockReport {
  applied: boolean
  /** Rows that got a real stock number (products, not services). */
  tracked: number
  skipped?: string
}

/**
 * Real stock into products.quantity.
 *
 * crm.product.list — the call this sync pages through — never returns
 * QUANTITY, so until 2026-09-23 the column was null on every row. Stock lives
 * in the catalog module and is read in one batched pass.
 *
 * IF THAT READ FAILS, THE COLUMN IS LEFT ALONE. This sync upserts whole rows,
 * so writing null would wipe every product's stock over one bad request.
 * Dropping the key from every row makes the upsert leave `quantity` as it was.
 *
 * public_products deliberately reports quantity as null (20260923120000), so
 * this reaches the app and checkout but not WordPress.
 */
async function applyStock(mapped: { id: string; quantity?: number | null }[]): Promise<StockReport> {
  try {
    const stock = await fetchAllCatalogStock()
    let tracked = 0
    for (const product of mapped) {
      product.quantity = mirrorQuantity(stock.get(product.id))
      if (product.quantity !== null) tracked++
    }
    logger.info('ProductSync', 'Stock applied', { tracked })
    return { applied: true, tracked }
  } catch (error) {
    for (const product of mapped) delete product.quantity
    const message = error instanceof Error ? error.message : String(error)
    logger.warn('ProductSync', 'Stock lookup failed; existing quantities kept', { error: message })
    return { applied: false, tracked: 0, skipped: message }
  }
}

/**
 * Full Bitrix -> Supabase product mirror refresh.
 *
 * Lives here rather than inside the Nitro task because Nitro tasks are not
 * registered in Vercel's serverless runtime — `runTask('sync:products')` fails
 * there with "Task is not available". The task now delegates to this, so the
 * scheduled path works on a long-running server while the HTTP endpoint calls
 * it directly on serverless.
 */
/**
 * Fill in product pictures from Bitrix's catalog images, via Cloudinary.
 *
 * Two jobs, and the first is the one that is easy to miss: this sync UPSERTS
 * whole rows, and a product whose only picture is a mirrored one has no image
 * in its Bitrix CRM fields — so without carrying the existing value forward,
 * every nightly run would overwrite image_url with null and un-picture the
 * catalogue.
 *
 * Carrying forward also means an already-mirrored product costs no API call.
 * Only products with no picture at all are candidates, and only
 * MIRROR_BUDGET_PER_RUN of them per run: mirroring is one Cloudinary call per
 * image, and a backlog of a thousand would not fit in a 60-second function.
 * The backlog drains over successive nights.
 *
 * A picture CHANGED in Bitrix is not detected here — that would need a call per
 * product, which is exactly what the budget exists to avoid. The webhook path
 * covers it: editing a product fires ONCRMPRODUCTUPDATE and syncSingleProduct
 * re-mirrors immediately. Nightly fills gaps, the webhook handles changes.
 */

interface MirrorableProduct {
  id: string
  image_url: string | null
  bitrix_image_id?: string | null
  gallery_urls: string[]
}

export interface MirrorReport {
  scanned: number
  found: number
  mirrored: number
  /** Extra photos copied this run (MORE_PHOTO), across all products. */
  galleryMirrored: number
  carried: number
  sweepComplete: boolean
  skipped?: string
}

/**
 * Fill in product pictures from Bitrix's catalog images, via Cloudinary.
 *
 * Three jobs, and the first is the one that is easy to miss: this sync UPSERTS
 * whole rows, and a mirrored product has no picture in its Bitrix CRM fields —
 * so without carrying the existing image_url forward, every nightly run would
 * overwrite it with null and un-picture the catalogue.
 *
 * Then DISCOVERY, in bulk. The first version asked Bitrix per product under a
 * budget of 25 a night, and since only 5 of 1156 products have a photo, that
 * budget was spent almost entirely on empty lookups — a picture 1035 places
 * down the queue was 41 nights from appearing. A batched sweep answers 50
 * products per call and covers the catalogue in about 26 seconds, so uploads
 * are attempted only where there is something to upload.
 *
 * Finally the UPLOADS, which stay capped: they are the expensive half, and a
 * bulk import of a thousand photos must not blow the 60-second function.
 *
 * The sweep is time-boxed and resumes from a cursor in sync_meta, so a slow
 * night covers less ground instead of timing out. A photo REPLACED in Bitrix is
 * still picked up immediately by the webhook path, which has no budget.
 */
const MIRROR_UPLOAD_BUDGET = 25
const DISCOVERY_DEADLINE_MS = 20_000
const CURSOR_KEY = 'image_scan_cursor'

async function readCursor(supabase: ReturnType<typeof getSupabaseAdminClient>): Promise<number> {
  const { data } = await supabase.from('sync_meta').select('value').eq('key', CURSOR_KEY).maybeSingle()
  const raw = (data as { value?: string } | null)?.value
  const parsed = Number.parseInt(raw ?? '0', 10)
  return Number.isFinite(parsed) && parsed >= 0 ? parsed : 0
}

async function writeCursor(supabase: ReturnType<typeof getSupabaseAdminClient>, value: number): Promise<void> {
  await supabase
    .from('sync_meta')
    .upsert({ key: CURSOR_KEY, value: String(value), updated_at: new Date().toISOString() } as never, {
      onConflict: 'key',
    })
}

async function applyMirroredImages(
  supabase: ReturnType<typeof getSupabaseAdminClient>,
  mapped: MirrorableProduct[],
): Promise<MirrorReport> {
  try {
    // Paged: PostgREST caps a response at 1000 rows. Unpaged, every product past
    // that had its mirrored photo forgotten on each run — reset to the proxy URL
    // and re-uploaded, spending the upload budget on photos already mirrored.
    interface ExistingRow {
      image_url: string | null
      bitrix_image_id: string | null
      gallery_urls: string[] | null
    }
    const existing = new Map<string, ExistingRow>()
    for (let from = 0; ; from += 1000) {
      const { data, error } = await supabase
        .from('products')
        .select('id, image_url, bitrix_image_id, gallery_urls')
        .order('id', { ascending: true })
        .range(from, from + 999)
      if (error) throw error
      const page = (data ?? []) as ({ id: string } & ExistingRow)[]
      for (const row of page) {
        existing.set(String(row.id), {
          image_url: row.image_url,
          bitrix_image_id: row.bitrix_image_id,
          gallery_urls: Array.isArray(row.gallery_urls) ? row.gallery_urls : null,
        })
      }
      if (page.length < 1000) break
    }

    // Two different sets, which is the whole reason galleries could not simply
    // ride along with the primary pass: a product that ALREADY has its main
    // photo is skipped for primaries, and those are exactly the products most
    // likely to carry extra MORE_PHOTO shots.
    const needPrimary: MirrorableProduct[] = []
    const needGallery: MirrorableProduct[] = []
    let carried = 0

    for (const product of mapped) {
      const prior = existing.get(product.id)

      // An admin-built gallery (PROPERTY_112) is a human's choice, so it is
      // left alone. Otherwise carry what is already mirrored BEFORE anything
      // else: this sync upserts whole rows, so an uncarried gallery is a wiped
      // one, the same trap image_url already has a comment about.
      if (!product.gallery_urls.length) {
        if (prior?.gallery_urls?.length) product.gallery_urls = prior.gallery_urls
        needGallery.push(product)
      }

      // A Cloudinary URL from Bitrix PROPERTY_102 wins — a human chose it. A
      // /api/bitrix-image proxy URL does not: it is a hop through our server to
      // an unoptimised original, so it is a candidate for replacement.
      if (product.image_url && !isProxiedBitrixImage(product.image_url)) continue

      if (prior?.bitrix_image_id && prior.image_url) {
        product.image_url = prior.image_url
        product.bitrix_image_id = prior.bitrix_image_id
        carried++
        continue
      }

      needPrimary.push(product)
    }

    if (!needPrimary.length && !needGallery.length) {
      return { scanned: 0, found: 0, mirrored: 0, galleryMirrored: 0, carried, sweepComplete: true }
    }

    // The sweep now covers every product that could want either kind of photo,
    // not only those missing a main picture. It is the same batched call either
    // way, and it stays time-boxed and cursor-resumable, so a wider set means a
    // slower lap rather than a longer function.
    const sweepIds = [...new Set([...needPrimary, ...needGallery].map((p) => p.id))]
    const cursor = await readCursor(supabase)
    const discovery = await discoverProductsWithImages(sweepIds, cursor, DISCOVERY_DEADLINE_MS)
    await writeCursor(supabase, discovery.nextIndex)

    // One shared budget, primaries first. A product with no picture at all is
    // worth more than a second angle on one that already has a picture, and a
    // single cap means this change cannot push the run past the 60s limit.
    let budget = MIRROR_UPLOAD_BUDGET
    let mirrored = 0

    for (const product of needPrimary) {
      const set = discovery.hits.get(product.id)
      if (!set?.primary || budget <= 0) continue
      budget--

      const result = await mirrorPrimaryImage(product.id, existing.get(product.id)?.bitrix_image_id)
      if (result && result !== 'unchanged') {
        product.image_url = result.url
        product.bitrix_image_id = result.imageId
        mirrored++
      }
    }

    let galleryMirrored = 0

    for (const product of needGallery) {
      const set = discovery.hits.get(product.id)
      // Not swept this lap: leave the carried gallery exactly as it is. Only a
      // product Bitrix actually answered for may have its gallery rewritten, so
      // an unfinished sweep can never empty one.
      if (!set) continue

      const result = await mirrorGalleryImages(product.id, set.gallery, product.gallery_urls, budget)
      budget -= result.uploaded
      galleryMirrored += result.uploaded
      product.gallery_urls = result.urls
    }

    const report: MirrorReport = {
      scanned: discovery.scanned,
      found: discovery.hits.size,
      mirrored,
      galleryMirrored,
      carried,
      sweepComplete: discovery.complete,
    }
    logger.info('ProductSync', 'Product images resolved', { ...report })
    return report
  } catch (error) {
    // Pictures are not worth failing a product sync over — but the outcome is
    // reported rather than swallowed, because a mirroring step that quietly
    // does nothing is indistinguishable from one that is not running at all.
    const message = error instanceof Error ? error.message : String(error)
    logger.warn('ProductSync', 'Image mirroring skipped', { error: message })
    return {
      scanned: 0,
      found: 0,
      mirrored: 0,
      galleryMirrored: 0,
      carried: 0,
      sweepComplete: false,
      skipped: message,
    }
  }
}

export async function syncAllProducts(): Promise<ProductSyncResult> {
  logger.info('ProductSync', 'Starting Bitrix product sync...')

  const config = useRuntimeConfig()
  const bitrixUrl = config.bitrixWebhookUrl as string

  if (!bitrixUrl) {
    const error = new Error('Bitrix Webhook URL is not configured')
    logger.error('ProductSync', 'Missing configuration', { error })
    throw error
  }

  const formattedBitrixUrl = bitrixUrl.endsWith('/') ? bitrixUrl : `${bitrixUrl}/`

  let start = 0
  let hasMore = true
  const allProducts: BitrixProduct[] = []

  const abortController = new AbortController()
  const timeoutId = setTimeout(() => {
    abortController.abort()
  }, 30000)

  try {
    while (hasMore) {
      const endpoint = `crm.product.list${start > 0 ? `?start=${start}` : ''}`

      const response = await $fetch<{ result: BitrixProduct[]; next?: number }>(`${formattedBitrixUrl}${endpoint}`, {
        method: 'POST',
        body: {
          limit: 50,
          filter: { ACTIVE: 'Y' },
          select: [
            'ID',
            'NAME',
            'PRICE',
            'QUANTITY',
            'CURRENCY_ID',
            'SECTION_ID',
            'ACTIVE',
            'PROPERTY_102',
            'PROPERTY_104',
            'PROPERTY_112',
            'PROPERTY_272',
            'PROPERTY_184',
            'DETAIL_PICTURE',
            'PREVIEW_PICTURE',
            'PROPERTY_44',
          ],
        },
        signal: abortController.signal,
      })

      if (response?.result && Array.isArray(response.result)) {
        allProducts.push(...response.result)
        logger.info('ProductSync', `Fetched ${allProducts.length} products so far...`)
      }

      if (typeof response?.next === 'number') {
        start = response.next
      } else {
        hasMore = false
      }
    }

    // One lookup for the whole run rather than per page. Never throws — a
    // failed section call leaves names null, not the sync broken.
    const sections = await getSectionMap()
    const mappedProducts = allProducts.map((p) => normalizeBitrixProduct(p, sections))
    const supabase = getSupabaseAdminClient()

    const images = await applyMirroredImages(supabase, mappedProducts)
    const stock = await applyStock(mappedProducts)

    if (mappedProducts.length > 0) {
      const { error: upsertError } = await supabase
        .from('products')
        .upsert(mappedProducts as never, { onConflict: 'id' })
      if (upsertError) throw upsertError
    }

    // Drop anything no longer active in Bitrix.
    const syncedIds = mappedProducts.map((p) => p.id)
    let deletedCount = 0

    if (syncedIds.length > 0) {
      const { data: deletedRows, error: deleteError } = await supabase
        .from('products')
        .delete()
        .not('id', 'in', `(${syncedIds.join(',')})`)
        .select('id')

      if (deleteError) throw deleteError
      deletedCount = deletedRows?.length || 0
    } else {
      const { data: deletedRows, error: deleteError } = await supabase
        .from('products')
        .delete()
        .neq('id', 'prevent-empty-error')
        .select('id')

      if (deleteError) throw deleteError
      deletedCount = deletedRows?.length || 0
    }

    const { error: metaError } = await supabase
      .from('sync_meta')
      .upsert({ key: 'products_last_synced', value: new Date().toISOString() } as never, { onConflict: 'key' })
    if (metaError) throw metaError

    logger.info('ProductSync', 'Sync complete', {
      synced: mappedProducts.length,
      deleted: deletedCount,
      stockTracked: stock.tracked,
    })
    return { synced: mappedProducts.length, deleted: deletedCount, images, stock }
  } catch (error) {
    if (abortController.signal.aborted) {
      const timeoutErr = new Error('Bitrix catalog fetch timed out after 30s')
      logger.error('ProductSync', 'Timeout error', { error: timeoutErr })
      throw timeoutErr
    }

    logger.error('ProductSync', 'Sync failed', { error })
    throw error
  } finally {
    clearTimeout(timeoutId)
  }
}
