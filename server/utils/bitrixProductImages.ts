import { bitrixFetch } from './bitrixAuth'
import { configureCloudinary, mirrorRemoteImageToCloudinary } from './productMedia'
import { logger } from './logger'

/**
 * Copies product photos out of Bitrix into Cloudinary.
 *
 * Where the pictures actually are: product photos uploaded in Bitrix live on
 * the CATALOG side, reachable only through `catalog.productImage.list`. The
 * CRM-side fields the sync already reads are empty — DETAIL_PICTURE and
 * PREVIEW_PICTURE are 0% populated across the catalogue, and PROPERTY_44
 * returns a portal-relative path needing authentication, which is the whole
 * reason /api/bitrix-image exists. Nothing was ever wrong with the fetching
 * code; it was reading fields nobody fills in.
 *
 * Why copy rather than link: the catalog API's `detailUrl` is a public
 * cdn.bitrix24.com link that would work directly, but it serves the raw file
 * with no format or size negotiation (a sampled PNG was 215 KB where
 * Cloudinary's f_auto,q_auto,w_1200 returns roughly 30 KB of WebP), and it
 * stops resolving if the product is deleted or the portal moves.
 */

interface BitrixProductImage {
  id?: number | string
  productId?: number | string
  detailUrl?: string
  downloadUrl?: string
  type?: string
}

export interface MirroredImage {
  imageId: string
  url: string
}

/** One Bitrix image worth copying: its id and the public CDN link to fetch. */
export interface BitrixImageRef {
  id: string
  url: string
}

export interface ProductImageSet {
  primary: BitrixImageRef | null
  /** MORE_PHOTO and friends, primary excluded, newest-last as Bitrix returns them. */
  gallery: BitrixImageRef[]
}

/**
 * How many extra photos per product reach the mirror.
 *
 * Matches what the consumers actually show: the WooCommerce plugin sideloads 8
 * and the admin console caps its own gallery at 10. Mirroring more would cost
 * Cloudinary uploads for images nothing renders.
 */
export const GALLERY_CAP = 8

/**
 * The image records Bitrix holds for a product.
 *
 * `downloadUrl` is deliberately dropped here and never returned. It is a
 * `/rest/<id>/<secret>/download/` link — it embeds the inbound-webhook
 * credential, so storing it in the mirror or sending it to a browser would
 * hand out read/write access to the whole CRM. Only `detailUrl` leaves this
 * function.
 */
export async function fetchProductImages(productId: string): Promise<BitrixProductImage[]> {
  try {
    const response = await bitrixFetch<{ result?: { productImages?: BitrixProductImage[] } }>(
      'catalog.productImage.list',
      { query: { productId } },
    )
    return response.result?.productImages ?? []
  } catch (error) {
    logger.warn('ProductImages', 'Could not list images for product', {
      productId,
      error: error instanceof Error ? error.message : String(error),
    })
    return []
  }
}

/**
 * Is this image_url only the authenticated Bitrix proxy?
 *
 * PROPERTY_44 gives a portal-relative path that needs credentials, so the
 * mapper wraps it in /api/bitrix-image. That counts as "has a picture" for
 * rendering, but NOT for mirroring: it is a hop through our own server to an
 * unoptimised original, and the same image is available on Bitrix's public CDN
 * where Cloudinary can fetch it once and serve WebP thereafter.
 *
 * Getting this wrong is what made the first version mirror nothing. The only
 * four products with catalog images are the same four with PROPERTY_44 set, so
 * treating a proxy URL as a finished picture skipped precisely the products
 * that had something to copy.
 */
export function isProxiedBitrixImage(url?: string | null): boolean {
  return Boolean(url && url.startsWith('/api/bitrix-image'))
}

/**
 * Split a product's Bitrix images into the one the site shows and the rest.
 *
 * Prefers the main photo when Bitrix distinguishes one; otherwise the first.
 * Whatever becomes primary is excluded from the gallery, so a product with a
 * single photo gets a picture and an empty gallery rather than the same image
 * twice.
 */
export function selectImages(images: BitrixProductImage[], galleryCap = GALLERY_CAP): ProductImageSet {
  const usable = images
    .filter((i) => i.detailUrl && i.id != null)
    .map<BitrixImageRef>((i) => ({ id: String(i.id), url: i.detailUrl! }))

  if (!usable.length) return { primary: null, gallery: [] }

  const detail = images.find((i) => i.type === 'DETAIL_PICTURE' && i.detailUrl && i.id != null)
  const primaryId = detail ? String(detail.id) : usable[0]!.id
  const primary = usable.find((i) => i.id === primaryId) ?? null

  return {
    primary,
    gallery: usable.filter((i) => i.id !== primaryId).slice(0, galleryCap),
  }
}

/**
 * Which Bitrix images a row's stored gallery already holds.
 *
 * Read back out of the Cloudinary public id (`novel_solar_bitrix/bitrix_<id>`)
 * rather than from a column of its own. That is safe here precisely because a
 * mirrored gallery is only ever written when the product has no admin-chosen
 * PROPERTY_112 gallery — the two never mix in one row, so every URL in a
 * mirrored gallery carries its Bitrix id. Re-uploading is cheap but not free,
 * and without this a nightly run would spend its whole budget on photos it
 * copied yesterday.
 */
export function mirroredImageIds(urls: readonly string[] | null | undefined): Set<string> {
  const ids = new Set<string>()
  for (const url of urls ?? []) {
    const match = /\/bitrix_(\d+)(?:\.[a-z0-9]+)?(?:$|[/?#])/i.exec(String(url))
    if (match) ids.add(match[1]!)
  }
  return ids
}

/** One upload. Returns null rather than throwing: a missing photo is not a broken sync. */
async function mirrorOne(productId: string, ref: BitrixImageRef): Promise<string | null> {
  try {
    configureCloudinary()
    // Bitrix filenames contain spaces ("Power Audit Engineer.png"), which make
    // an invalid URL if passed through unencoded.
    const url = await mirrorRemoteImageToCloudinary(encodeURI(ref.url), `bitrix_${ref.id}`)
    return url
  } catch (error) {
    logger.warn('ProductImages', 'Mirror failed', {
      productId,
      imageId: ref.id,
      error: error instanceof Error ? error.message : String(error),
    })
    return null
  }
}

export interface GalleryMirrorResult {
  urls: string[]
  uploaded: number
}

/**
 * Bring a product's extra photos across, reusing whatever is already mirrored.
 *
 * `existing` is the row's current gallery; its already-copied images are kept
 * in place and only genuinely new Bitrix photos consume budget. A run that hits
 * the budget keeps what it managed — the next run continues rather than
 * restarting, and a partial gallery is better than none.
 */
export async function mirrorGalleryImages(
  productId: string,
  refs: readonly BitrixImageRef[],
  existing: readonly string[],
  budget: number,
): Promise<GalleryMirrorResult> {
  if (!refs.length) return { urls: [], uploaded: 0 }

  const have = mirroredImageIds(existing)
  const byId = new Map<string, string>()
  for (const url of existing) {
    const id = [...mirroredImageIds([url])][0]
    if (id) byId.set(id, url)
  }

  const urls: string[] = []
  let uploaded = 0
  let left = budget

  for (const ref of refs) {
    const kept = have.has(ref.id) ? byId.get(ref.id) : undefined
    if (kept) {
      urls.push(kept)
      continue
    }
    if (left <= 0) continue

    left--
    const url = await mirrorOne(productId, ref)
    if (url) {
      urls.push(url)
      uploaded++
    }
  }

  if (uploaded) {
    logger.info('ProductImages', 'Mirrored gallery images', { productId, uploaded, total: urls.length })
  }

  return { urls, uploaded }
}

/**
 * Mirror a product's primary Bitrix photo, returning null when there is none.
 *
 * `alreadyMirrored` is the `bitrix_image_id` currently on the row. When it
 * matches, no upload happens — that check is what keeps a nightly walk of
 * ~1150 products from re-uploading the entire catalogue every night.
 */
export async function mirrorPrimaryImage(
  productId: string,
  alreadyMirrored?: string | null,
): Promise<MirroredImage | null | 'unchanged'> {
  const { primary } = selectImages(await fetchProductImages(productId))
  if (!primary) return null

  if (alreadyMirrored && alreadyMirrored === primary.id) return 'unchanged'

  // Never fatal. A product without a picture is a worse page, not a broken
  // sync, and the next run retries.
  const url = await mirrorOne(productId, primary)
  if (!url) return null

  logger.info('ProductImages', 'Mirrored image to Cloudinary', { productId, imageId: primary.id })
  return { imageId: primary.id, url }
}

/**
 * Everything a product has in Bitrix, for callers that then decide what to copy.
 *
 * Used by the webhook path, which has no discovery sweep to read from.
 */
export async function fetchImageSet(productId: string): Promise<ProductImageSet> {
  return selectImages(await fetchProductImages(productId))
}

/**
 * Which of these products actually have a photo in Bitrix.
 *
 * Asking per product is what made the first version useless: a budget of 25
 * lookups per night, spent almost entirely on products with nothing, meant a
 * picture 1035 places down the queue was 41 nights away. Bitrix's `batch`
 * answers 50 products per HTTP call, so the whole 1156-product catalogue costs
 * ~24 calls and about 26 seconds.
 *
 * Time-boxed and resumable rather than unconditional, because 26 seconds is a
 * large slice of a 60-second function and this portal has timed out before.
 * The caller persists `nextIndex` and resumes there, so a slow night sweeps
 * less and the following run continues instead of restarting.
 */
export interface Discovery {
  /**
   * Product id -> everything Bitrix holds for it.
   *
   * The sweep already fetches each product's full image list, so keeping the
   * gallery alongside the primary costs nothing and saves the upload step a
   * second round trip per product.
   */
  hits: Map<string, ProductImageSet>
  nextIndex: number
  complete: boolean
  scanned: number
}

const BATCH_SIZE = 50

export async function discoverProductsWithImages(
  productIds: string[],
  startIndex: number,
  deadlineMs: number,
): Promise<Discovery> {
  const hits = new Map<string, ProductImageSet>()
  const started = Date.now()
  let index = startIndex >= productIds.length ? 0 : startIndex
  let scanned = 0

  while (index < productIds.length) {
    if (Date.now() - started > deadlineMs) {
      return { hits, nextIndex: index, complete: false, scanned }
    }

    const chunk = productIds.slice(index, index + BATCH_SIZE)
    const cmd: Record<string, string> = {}
    chunk.forEach((id, i) => {
      cmd[`c${i}`] = `catalog.productImage.list?productId=${encodeURIComponent(id)}`
    })

    try {
      const response = await bitrixFetch<{ result?: { result?: Record<string, { productImages?: BitrixProductImage[] }> } }>(
        'batch',
        { method: 'POST', body: { halt: 0, cmd } },
      )
      const results = response.result?.result ?? {}
      chunk.forEach((id, i) => {
        const set = selectImages(results[`c${i}`]?.productImages ?? [])
        if (set.primary) hits.set(id, set)
      })
    } catch (error) {
      // One bad batch should not end the sweep; the cursor moves past it and
      // the next run picks those products up again on the following lap.
      logger.warn('ProductImages', 'Discovery batch failed', {
        from: index,
        error: error instanceof Error ? error.message : String(error),
      })
    }

    scanned += chunk.length
    index += BATCH_SIZE
  }

  return { hits, nextIndex: 0, complete: true, scanned }
}

