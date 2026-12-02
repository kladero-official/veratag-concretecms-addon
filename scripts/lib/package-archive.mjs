import fs from 'node:fs'
import path from 'node:path'
import zlib from 'node:zlib'

const EPOCH_DOS_DATE = 0x5021 // 2020-01-01
const EPOCH_DOS_TIME = 0
const crcTable = Array.from({ length: 256 }, (_, index) => {
  let value = index
  for (let step = 0; step < 8; step++) value = value & 1 ? 0xedb88320 ^ (value >>> 1) : value >>> 1
  return value >>> 0
})
export function crc32(bytes) {
  let hash = 0xffffffff
  for (const byte of bytes) hash = crcTable[(hash ^ byte) & 0xff] ^ (hash >>> 8)
  return (hash ^ 0xffffffff) >>> 0
}
export function walk(root, prefix = '') {
  const output = []
  for (const entry of fs.readdirSync(root, { withFileTypes: true }).sort((a, b) => a.name < b.name ? -1 : a.name > b.name ? 1 : 0)) {
    if (entry.isSymbolicLink()) throw Error(`Symlink prohibited: ${entry.name}`)
    const rel = prefix ? `${prefix}/${entry.name}` : entry.name
    if (entry.isDirectory()) output.push(...walk(path.join(root, entry.name), rel))
    else if (entry.isFile()) output.push(rel)
    else throw Error(`Unsupported filesystem object: ${rel}`)
  }
  return output
}
export function createZip(root, destination, packagePrefix) {
  const files = walk(root)
  if (!packagePrefix || !/^[a-z0-9-]+$/.test(packagePrefix)) throw Error('Unsafe ZIP package prefix.')
  const local = []
  const central = []
  let offset = 0
  if (files.length > 65535) throw Error('ZIP entry limit exceeded (ZIP64 is not supported).')
  for (const rel of files) {
    if (rel.split('/').some((segment) => segment === '..' || segment === '.' || segment === '') || rel.includes('\\')) throw Error(`Unsafe ZIP path: ${rel}`)
    const name = Buffer.from(`${packagePrefix}/${rel}`, 'utf8')
    if (name.length > 65535) throw Error(`ZIP path length exceeds the limit: ${rel}`)
    const original = fs.readFileSync(path.join(root, ...rel.split('/')))
    const normalized = /\.(?:php|js|mjs|ts|tsx|css|json|md|xml|txt|svg|html|yml|yaml)$/i.test(rel) ? Buffer.from(original.toString('utf8').replaceAll('\r\n', '\n')) : original
    const packed = zlib.deflateRawSync(normalized, { level: 9 })
    if (normalized.length > 0xffffffff || packed.length > 0xffffffff || offset > 0xffffffff) {
      throw Error(`ZIP64 limits exceeded: ${rel}`)
    }
    const crc = crc32(normalized)
    const header = Buffer.alloc(30)
    header.writeUInt32LE(0x04034b50, 0)
    header.writeUInt16LE(20, 4)
    header.writeUInt16LE(0x0800, 6)
    header.writeUInt16LE(8, 8)
    header.writeUInt16LE(EPOCH_DOS_TIME, 10)
    header.writeUInt16LE(EPOCH_DOS_DATE, 12)
    header.writeUInt32LE(crc, 14)
    header.writeUInt32LE(packed.length, 18)
    header.writeUInt32LE(normalized.length, 22)
    header.writeUInt16LE(name.length, 26)
    local.push(header, name, packed)
    const record = Buffer.alloc(46)
    record.writeUInt32LE(0x02014b50, 0)
    record.writeUInt16LE(20, 4)
    record.writeUInt16LE(20, 6)
    record.writeUInt16LE(0x0800, 8)
    record.writeUInt16LE(8, 10)
    record.writeUInt16LE(EPOCH_DOS_TIME, 12)
    record.writeUInt16LE(EPOCH_DOS_DATE, 14)
    record.writeUInt32LE(crc, 16)
    record.writeUInt32LE(packed.length, 20)
    record.writeUInt32LE(normalized.length, 24)
    record.writeUInt16LE(name.length, 28)
    record.writeUInt32LE(offset, 42)
    central.push(record, name)
    offset += header.length + name.length + packed.length
  }
  const size = central.reduce((sum, buffer) => sum + buffer.length, 0)
  if (size > 0xffffffff || offset + size > 0xffffffff) throw Error('ZIP central directory exceeds ZIP64 limits.')
  const end = Buffer.alloc(22)
  end.writeUInt32LE(0x06054b50, 0)
  end.writeUInt16LE(files.length, 8)
  end.writeUInt16LE(files.length, 10)
  end.writeUInt32LE(size, 12)
  end.writeUInt32LE(offset, 16)
  fs.mkdirSync(path.dirname(destination), { recursive: true })
  fs.writeFileSync(destination, Buffer.concat([...local, ...central, end]))
  return files.length
}
