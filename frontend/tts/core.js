// Text-to-speech shared by the Netlify function, the Vercel function and the Vite dev server,
// so the phrasebook can speak every language without the traveler installing anything.
//
// Default provider: Google Translate's public speech endpoint. It needs no key, but it is
// unofficial and could be rate limited or changed. For a more dependable site, set these two
// environment variables on Netlify/Vercel and Microsoft Azure Speech (official, has a free tier)
// is used instead:  AZURE_TTS_KEY  and  AZURE_TTS_REGION  (for example "southeastasia").

export class TtsError extends Error {
  constructor(message, status) {
    super(message)
    this.status = status
  }
}

const MAX_LENGTH = 200

// Language code used by the phrasebook -> Google language, and the Azure neural voice.
const LANGUAGES = {
  es: { google: 'es', azure: 'es-ES-ElviraNeural' },
  fr: { google: 'fr', azure: 'fr-FR-DeniseNeural' },
  de: { google: 'de', azure: 'de-DE-KatjaNeural' },
  it: { google: 'it', azure: 'it-IT-ElsaNeural' },
  id: { google: 'id', azure: 'id-ID-GadisNeural' },
  ar: { google: 'ar', azure: 'ar-SA-ZariyahNeural' },
  zh: { google: 'zh-CN', azure: 'zh-CN-XiaoxiaoNeural' },
  ja: { google: 'ja', azure: 'ja-JP-NanamiNeural' },
  th: { google: 'th', azure: 'th-TH-PremwadeeNeural' },
  tr: { google: 'tr', azure: 'tr-TR-EmelNeural' },
}

const escapeXml = (text) =>
  text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;')

async function viaGoogle(text, language) {
  const url = `https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl=${language.google}&q=${encodeURIComponent(text)}`
  const res = await fetch(url, {
    headers: {
      'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
      Referer: 'https://translate.google.com/',
    },
    signal: AbortSignal.timeout(8000),
  })

  if (!res.ok || !(res.headers.get('content-type') || '').includes('audio')) {
    throw new TtsError(`The speech provider answered ${res.status}`, 502)
  }

  return { audio: Buffer.from(await res.arrayBuffer()), contentType: 'audio/mpeg' }
}

async function viaAzure(text, language, env) {
  if (!/^[a-z0-9-]+$/i.test(env.AZURE_TTS_REGION)) throw new TtsError('Invalid AZURE_TTS_REGION', 500)

  const locale = language.azure.split('-').slice(0, 2).join('-')
  const ssml = `<speak version="1.0" xml:lang="${locale}"><voice name="${language.azure}">${escapeXml(text)}</voice></speak>`

  const res = await fetch(`https://${env.AZURE_TTS_REGION}.tts.speech.microsoft.com/cognitiveservices/v1`, {
    method: 'POST',
    headers: {
      'Ocp-Apim-Subscription-Key': env.AZURE_TTS_KEY,
      'Content-Type': 'application/ssml+xml',
      'X-Microsoft-OutputFormat': 'audio-24khz-48kbitrate-mono-mp3',
      'User-Agent': 'voyenta-phrasebook',
    },
    body: ssml,
    signal: AbortSignal.timeout(8000),
  })

  if (!res.ok) throw new TtsError(`The speech provider answered ${res.status}`, 502)

  return { audio: Buffer.from(await res.arrayBuffer()), contentType: 'audio/mpeg' }
}

export async function synthesize(text, lang, env = process.env) {
  const language = LANGUAGES[lang]
  const clean = typeof text === 'string' ? text.replace(/\s+/g, ' ').trim() : ''

  if (!language) throw new TtsError('Unsupported language', 400)
  if (!clean || clean.length > MAX_LENGTH) throw new TtsError(`Text must be 1 to ${MAX_LENGTH} characters`, 400)

  return env.AZURE_TTS_KEY && env.AZURE_TTS_REGION ? viaAzure(clean, language, env) : viaGoogle(clean, language)
}

// Phrases never change, so browsers and the host's CDN may keep each clip for a year.
export const AUDIO_CACHE = 'public, max-age=31536000, immutable'
