/**
 * Generates the WordPress plugin's category map from shared/productCategories.ts.
 *
 * The WooCommerce store gets Bitrix section names raw, so it ends up with
 * "Inverter", "Inverters", "Hybrid Inverter" and "Power Inverter" as four
 * separate categories competing for one search term, where the Nuxt shop shows
 * a single "Inverters". That mapping already exists in this repo; the plugin
 * just could not read it, being PHP.
 *
 * Transcribing it by hand would drift the moment someone adds a Bitrix section,
 * and the drift would be silent. So the map is generated from the real module
 * through esbuild - the same discipline the promo-discount checks use - and the
 * result is committed, so any change shows up in a diff.
 *
 *   node scripts/generate-wp-category-map.mjs
 */
import { build } from 'esbuild'
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const ROOT = resolve(import.meta.dirname, '..')
const SOURCE = join(ROOT, 'shared', 'productCategories.ts')
const TARGET = join(ROOT, 'wordpress', 'novelsolar-bitrix-sync', 'includes', 'category-map.php')

const php = (s) => "'" + String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'"

const dir = await mkdtemp(join(tmpdir(), 'nsbs-catmap-'))
try {
  const out = join(dir, 'categories.mjs')
  await build({
    entryPoints: [SOURCE],
    outfile: out,
    bundle: true,
    format: 'esm',
    platform: 'node',
    logLevel: 'silent',
  })

  const mod = await import(pathToFileURL(out).href)
  const { CATEGORY_GROUPS, EXCLUDED_SECTIONS, FALLBACK_GROUP_ID } = mod

  const fallback = CATEGORY_GROUPS.find((g) => g.id === FALLBACK_GROUP_ID)
  if (!fallback) throw new Error(`FALLBACK_GROUP_ID ${FALLBACK_GROUP_ID} is not a group`)

  // First listing wins, exactly as sectionMap() in the source does it.
  const sections = new Map()
  for (const group of CATEGORY_GROUPS) {
    for (const section of group.sections) {
      const key = section.trim().toLowerCase()
      if (!sections.has(key)) sections.set(key, group.name)
    }
  }

  const lines = []
  lines.push('<?php')
  lines.push('/**')
  lines.push(' * Bitrix section name -> WooCommerce product category.')
  lines.push(' *')
  lines.push(' * GENERATED FILE - do not edit by hand.')
  lines.push(' * Source:    shared/productCategories.ts')
  lines.push(' * Regenerate: node scripts/generate-wp-category-map.mjs')
  lines.push(' *')
  lines.push(' * Keys are section names trimmed and lowercased; compare the same way.')
  lines.push(' * This is the same grouping the Nuxt storefront shows, so both shops present')
  lines.push(' * one taxonomy and no two categories compete for the same search term.')
  lines.push(' */')
  lines.push('')
  lines.push("if ( ! defined( 'ABSPATH' ) ) {")
  lines.push('\texit;')
  lines.push('}')
  lines.push('')
  lines.push('return array(')
  lines.push(`\t'fallback' => ${php(fallback.name)},`)
  lines.push("\t// Not merchandise: these keep their own section name rather than")
  lines.push('\t// being swept into the fallback category.')
  lines.push('\t\'excluded\' => array(')
  for (const s of EXCLUDED_SECTIONS) lines.push(`\t\t${php(s.trim().toLowerCase())},`)
  lines.push('\t),')
  lines.push("\t'sections' => array(")
  for (const [key, name] of sections) {
    lines.push(`\t\t${php(key)} => ${php(name)},`)
  }
  lines.push('\t),')
  lines.push(');')
  lines.push('')

  const body = lines.join('\n')
  const groups = new Set(sections.values())

  // --probes <file>: what the PHP side should answer for a set of section
  // names, computed with the website's own groupIdForSection(). The PHP test
  // compares against this, so the two implementations check each other rather
  // than a transcription of either.
  const probesAt = process.argv.indexOf('--probes')
  if (probesAt !== -1) {
    const names = new Map(CATEGORY_GROUPS.map((g) => [g.id, g.name]))
    const probes = [
      ...CATEGORY_GROUPS.flatMap((g) => g.sections),
      'SERVICES', 'services', ' Services ',
      'SOLAR PANEL', '  Solar Panel  ', 'solar panel',
      'HYBRID INVERTER', 'Power Inverter', 'Solar Generator',
      'Totally New Section', 'Widget', '',
    ]
    const expected = {}
    for (const p of probes) {
      // Not merchandise, or nothing to map: the plugin leaves it alone.
      if (mod.isExcludedSection(p) || p.trim() === '') {
        expected[p] = p
        continue
      }
      expected[p] = names.get(mod.groupIdForSection(p, 'solar')) ?? p
    }
    await writeFile(process.argv[probesAt + 1], JSON.stringify(expected, null, 1), 'utf8')
    console.log(`${Object.keys(expected).length} probes written`)
    process.exit(0)
  }

  // --check: fail if the committed PHP no longer matches the TypeScript.
  if (process.argv.includes('--check')) {
    let current = null
    try {
      current = await readFile(TARGET, 'utf8')
    } catch {
      console.error(`MISSING ${TARGET} - run: node scripts/generate-wp-category-map.mjs`)
      process.exit(1)
    }
    if (current.replace(/\r\n/g, '\n') !== body) {
      console.error('STALE: the committed category map no longer matches shared/productCategories.ts')
      console.error('       run: node scripts/generate-wp-category-map.mjs')
      process.exit(1)
    }
    console.log(`up to date: ${sections.size} sections -> ${groups.size} categories`)
    process.exit(0)
  }

  await writeFile(TARGET, body, 'utf8')
  console.log(`wrote ${TARGET}`)
  console.log(`  ${sections.size} Bitrix sections -> ${groups.size} categories`)
  console.log(`  fallback: ${fallback.name}`)
  console.log(`  excluded: ${EXCLUDED_SECTIONS.join(', ') || 'none'}`)
} finally {
  await rm(dir, { recursive: true, force: true })
}
