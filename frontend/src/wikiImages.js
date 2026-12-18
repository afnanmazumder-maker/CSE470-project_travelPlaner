// Place photos from Wikipedia / Wikimedia Commons (free, CORS-enabled, no API key).
// A destination or attraction image saved in your own database always wins; this is the fallback.
//
// Performance: results are cached in memory + localStorage (7 days), identical requests are
// shared, and at most MAX_PARALLEL requests are in flight at once so scrolling stays smooth.

const API = 'https://en.wikipedia.org/w/api.php'
const REST = 'https://en.wikipedia.org/api/rest_v1'
const PREFIX = 'voy:img:v1:'
const TTL = 7 * 24 * 60 * 60 * 1000
const MAX_PARALLEL = 4
const JUNK = /\.svg|flag|icon|logo|map|locator|coat[_ ]of|symbol|blank|ambox|question|edit-|wikidata|pictogram|commons-|disambig|portal|\.ogg|\.webm|\.gif/i

const mem = new Map()
const inflight = new Map()
let active = 0
const queue = []

function readCache(key) {
  if (mem.has(key)) return mem.get(key)
  try {
    const raw = localStorage.getItem(PREFIX + key)
    if (!raw) return undefined
    const { t, v } = JSON.parse(raw)
    if (Date.now() - t > TTL) return undefined
    mem.set(key, v)
    return v
  } catch {
    return undefined
  }
}

function writeCache(key, v) {
  mem.set(key, v)
  try {
    localStorage.setItem(PREFIX + key, JSON.stringify({ t: Date.now(), v }))
  } catch {
    /* storage full or blocked: memory cache still works */
  }
}

function limited(task) {
  return new Promise((resolve, reject) => {
    const run = () => {
      active++
      task().then(resolve, reject).finally(() => {
        active--
        queue.shift()?.()
      })
    }
    if (active < MAX_PARALLEL) run()
    else queue.push(run)
  })
}

function cached(key, loader) {
  const hit = readCache(key)
  if (hit !== undefined) return Promise.resolve(hit)
  if (inflight.has(key)) return inflight.get(key)

  const p = limited(loader)
    .then((v) => {
      writeCache(key, v)
      return v
    })
    .catch(() => null) // failures are not cached, so a later visit retries
    .finally(() => inflight.delete(key))

  inflight.set(key, p)
  return p
}

export function peekPlaceImage(query, width = 800) {
  const v = readCache(`s:${width}:${query}`)
  return v === undefined ? undefined : v
}

export function peekGallery(name, country) {
  const v = readCache(`g:${name}|${country}`)
  return v === undefined ? undefined : v
}

export function saveDataOn() {
  return Boolean(navigator.connection?.saveData)
}

// One representative photo for a place name, e.g. "Louvre Museum Paris".
export function findPlaceImage(query, width = 800) {
  return cached(`s:${width}:${query}`, async () => {
    const url = `${API}?action=query&format=json&origin=*&generator=search&gsrlimit=4&gsrsearch=${encodeURIComponent(query)}&prop=pageimages&piprop=thumbnail&pithumbsize=${width}`
    const res = await fetch(url)
    if (!res.ok) throw new Error('wiki search failed')
    const pages = Object.values((await res.json()).query?.pages ?? {}).sort((a, b) => a.index - b.index)
    const hit = pages.find((p) => p.thumbnail?.source)
    return hit ? { src: hit.thumbnail.source, title: hit.title } : null
  })
}

function fileUrl(fileTitle, width) {
  const name = fileTitle.replace(/^File:/i, '')
  return `https://commons.wikimedia.org/wiki/Special:FilePath/${encodeURIComponent(name)}?width=${width}`
}

// Up to `max` photos of a destination, for the gallery.
export function findGallery(name, country, max = 9) {
  return cached(`g:${name}|${country}`, async () => {
    const find = await fetch(
      `${API}?action=query&format=json&origin=*&list=search&srlimit=1&srsearch=${encodeURIComponent(`${name} ${country}`)}`,
    )
    if (!find.ok) throw new Error('wiki search failed')
    const title = (await find.json()).query?.search?.[0]?.title
    if (!title) return []

    const res = await fetch(`${REST}/page/media-list/${encodeURIComponent(title.replace(/ /g, '_'))}`)
    if (!res.ok) throw new Error('wiki media failed')
    const items = (await res.json()).items ?? []

    const seen = new Set()
    return items
      .filter((i) => i.type === 'image' && i.title && !JUNK.test(i.title))
      .filter((i) => (seen.has(i.title) ? false : seen.add(i.title)))
      .slice(0, max)
      .map((i) => ({
        title: i.title.replace(/^File:/i, '').replace(/\.[a-z]+$/i, '').replace(/[_]/g, ' '),
        alt: i.caption?.text || `${name}`,
        src: fileUrl(i.title, 900),
        full: fileUrl(i.title, 1800),
        page: `https://commons.wikimedia.org/wiki/${encodeURI(i.title)}`,
      }))
  })
}
