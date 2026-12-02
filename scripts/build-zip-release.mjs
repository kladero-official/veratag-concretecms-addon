import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { createZip } from './lib/package-archive.mjs'

const root = fileURLToPath(new URL('../', import.meta.url))
const pkg = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'))
if (typeof pkg.name !== 'string' || !/^[a-z][a-z0-9-]+$/.test(pkg.name) || !/^\d+\.\d+\.\d+$/.test(pkg.version)) {
  throw Error('Invalid release package name or version.')
}
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'veratag-release-'))
try {
  const required = ['controller.php', 'composer.json', 'db.xml', 'tasks.xml', 'icon.png', 'assets', 'src/php', 'controllers', 'single_pages', 'elements', 'LICENSE', 'TRADEMARKS.md', 'THIRD_PARTY_NOTICES.txt']
  for (const relative of required) {
    const absolute = path.join(root, relative)
    if (!fs.existsSync(absolute)) throw Error(`Missing runtime file: ${relative}`)
    fs.cpSync(absolute, path.join(dir, relative), { recursive: true, errorOnExist: true, force: false })
  }
  if (!fs.existsSync(path.join(dir, 'assets/admin/veratag-admin-ui.js'))) throw Error('Compiled admin UI is missing. Run npm run build:ui.')
  const controller = path.join(dir, 'controller.php')
  fs.writeFileSync(controller, fs.readFileSync(controller, 'utf8').replace(/protected \$pkgVersion = '[^']+';/, `protected $pkgVersion = '${pkg.version}';`))
  const out = path.join(root, 'dist', `${pkg.name}-${pkg.version}.zip`)
  console.log(`zip:release: wrote ${out} (${createZip(dir, out, 'veratag')} entries)`)
} finally {
  fs.rmSync(dir, { force: true, recursive: true })
}
