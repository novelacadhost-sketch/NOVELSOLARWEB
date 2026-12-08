/**
 * Generates the order-bridge plugin's branch list from app/utils/locations.ts.
 *
 * WooCommerce records no branch. "Pickup at a Branch (Select location)" is only
 * a shipping-method label; the local_pickup instance behind it is a shipping
 * zone, not a shop. So a WooCommerce order would reach Bitrix with no branch,
 * the deal would read "Warehouse: not matched automatically", and no branch
 * manager would be messaged.
 *
 * The registry that fixes that already exists here and already drives the Nuxt
 * checkout, carrying the iblock-28 element id the Bitrix Deal "Branch" field
 * points at. The plugin simply could not read it, being PHP.
 *
 * Transcribing it by hand would drift the moment a branch opens or closes, and
 * silently: a customer would be offered a branch that no longer exists, or a
 * new one would never appear. So it is generated from the real module through
 * esbuild - the same discipline the category map uses - and committed, so any
 * change shows up in a diff.
 *
 *   node scripts/generate-wp-branches.mjs
 *   node scripts/generate-wp-branches.mjs --check    # fail on drift (CI)
 */
import { build } from 'esbuild'
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const ROOT = resolve(import.meta.dirname, '..')
const SOURCE = join(ROOT, 'app', 'utils', 'locations.ts')
const TARGET = join(ROOT, 'wordpress', 'novelsolar-order-bridge', 'includes', 'branches.php')

const CHECK = process.argv.includes('--check')

const BACKSLASH = String.fromCharCode(92)
const QUOTE = String.fromCharCode(39)
const TAB = String.fromCharCode(9)
const NL = String.fromCharCode(10)

const php = (value) => {
  const escaped = String(value)
    .split(BACKSLASH)
    .join(BACKSLASH + BACKSLASH)
    .split(QUOTE)
    .join(BACKSLASH + QUOTE)
  return QUOTE + escaped + QUOTE
}

const dir = await mkdtemp(join(tmpdir(), 'nsob-branches-'))
let generated
try {
  const out = join(dir, 'locations.mjs')
  await build({
    entryPoints: [SOURCE],
    outfile: out,
    bundle: true,
    format: 'esm',
    platform: 'node',
    logLevel: 'silent',
  })

  const { branches } = await import(pathToFileURL(out).href)

  if (!Array.isArray(branches) || branches.length === 0) {
    throw new Error('locations.ts exported no branches')
  }

  // A branch with no bitrixId cannot be put on a deal, so it must never be
  // offered at checkout: the customer would pick it and the order would arrive
  // carrying nothing usable. Fail loudly rather than quietly dropping it.
  const unusable = branches.filter((b) => !b.bitrixId || !b.name)
  if (unusable.length > 0) {
    throw new Error('branches missing bitrixId or name: ' + unusable.map((b) => b.name || '(unnamed)').join(', '))
  }

  const seen = new Set()
  for (const b of branches) {
    if (seen.has(b.bitrixId)) throw new Error('duplicate bitrixId ' + b.bitrixId + ' (' + b.name + ')')
    seen.add(b.bitrixId)
  }

  const lines = []
  lines.push('<?php')
  lines.push('/**')
  lines.push(' * Novel Solar branches, as offered at WooCommerce checkout.')
  lines.push(' *')
  lines.push(' * GENERATED FILE - do not edit by hand.')
  lines.push(' * Source:     app/utils/locations.ts')
  lines.push(' * Regenerate: node scripts/generate-wp-branches.mjs')
  lines.push(' *')
  lines.push(' * bitrix_id is the iblock 28 element id, which is what the Bitrix Deal')
  lines.push(' * "Branch" field points at - so send that, never the name. It is also what')
  lines.push(' * resolves the warehouse to pick from and the branch manager to message.')
  lines.push(' *')
  lines.push(' * ' + branches.length + ' branches at generation time.')
  lines.push(' */')
  lines.push('')
  lines.push('if ( ! defined( ' + php('ABSPATH') + ' ) ) {')
  lines.push(TAB + 'exit;')
  lines.push('}')
  lines.push('')
  lines.push('return array(')
  for (const b of branches) {
    lines.push(TAB + 'array(')
    lines.push(TAB + TAB + php('bitrix_id') + ' => ' + php(b.bitrixId) + ',')
    lines.push(TAB + TAB + php('name') + '      => ' + php(b.name) + ',')
    lines.push(TAB + TAB + php('city') + '      => ' + php(b.city || '') + ',')
    lines.push(TAB + TAB + php('state') + '     => ' + php(b.state || '') + ',')
    lines.push(TAB + TAB + php('address') + '   => ' + php(b.address || '') + ',')
    lines.push(TAB + '),')
  }
  lines.push(');')
  lines.push('')

  generated = lines.join(NL)
} finally {
  await rm(dir, { recursive: true, force: true })
}

if (CHECK) {
  const current = await readFile(TARGET, 'utf8').catch(() => null)
  if (current !== generated) {
    console.error('branches.php is out of date with app/utils/locations.ts.')
    console.error('Run: node scripts/generate-wp-branches.mjs')
    process.exit(1)
  }
  console.log('branches.php is up to date.')
} else {
  await writeFile(TARGET, generated, 'utf8')
  console.log('Wrote ' + TARGET)
}
