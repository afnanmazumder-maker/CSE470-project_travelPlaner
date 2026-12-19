// Reads a phrase aloud for the phrasebook.
//
// 1. Uses a voice installed on the device (Web Speech API), picking one that really matches the
//    language. Setting only `utterance.lang` is not enough: when no voice exists for that language
//    the browser stays silent, which is what happened for Arabic and Thai (Chrome ships no voices
//    for them, and Windows only has them if the language pack is installed).
// 2. If the device has no such voice, asks the site's own /api/tts function for the audio. That is
//    a small serverless function (Netlify, Vercel, or the Vite dev server) that fetches the speech
//    on the server, so the traveler installs nothing. See tts/core.js.
// 3. If both fail, speak() throws so the page can tell the traveler why.

const LOCALES = {
  es: 'es-ES', fr: 'fr-FR', de: 'de-DE', it: 'it-IT', id: 'id-ID',
  ar: 'ar-SA', zh: 'zh-CN', ja: 'ja-JP', th: 'th-TH', tr: 'tr-TR',
}

let voicesPromise = null
let onlineAudio = null

// Browsers load their voice list asynchronously, so getVoices() can be empty at first.
function loadVoices() {
  const synth = window.speechSynthesis
  if (!synth) return Promise.resolve([])

  if (!voicesPromise) {
    voicesPromise = new Promise((resolve) => {
      const ready = synth.getVoices()
      if (ready.length) {
        resolve(ready)
        return
      }
      const finish = () => resolve(synth.getVoices())
      synth.addEventListener('voiceschanged', finish, { once: true })
      setTimeout(finish, 1500)
    }).then((voices) => {
      if (voices.length === 0) voicesPromise = null // try again next time
      return voices
    })
  }

  return voicesPromise
}

export function findVoice(voices, code) {
  const wanted = (LOCALES[code] || code).toLowerCase()
  const normalise = (voice) => voice.lang.replace('_', '-').toLowerCase() // Android reports "ar_SA"

  return (
    voices.find((voice) => normalise(voice) === wanted) ||
    voices.find((voice) => normalise(voice).split('-')[0] === code)
  )
}

function speakOnDevice(text, voice) {
  return new Promise((resolve, reject) => {
    const utterance = new SpeechSynthesisUtterance(text)
    utterance.voice = voice
    utterance.lang = voice.lang
    utterance.rate = 0.85
    utterance.onstart = resolve
    utterance.onerror = (event) => (['interrupted', 'canceled'].includes(event.error) ? resolve() : reject(new Error(event.error)))
    window.speechSynthesis.speak(utterance)
  })
}

function speakOnline(text, code) {
  return new Promise((resolve, reject) => {
    const audio = new Audio(`/api/tts?lang=${encodeURIComponent(code)}&text=${encodeURIComponent(text)}`)
    audio.onerror = () => reject(new Error('online voice failed'))
    onlineAudio = audio
    audio.play().then(resolve, reject)
  })
}

export function stopSpeaking() {
  window.speechSynthesis?.cancel()
  onlineAudio?.pause()
}

// Phrases list alternatives like "ครับ/ค่ะ"; read only the first so "slash" is never spoken.
const spoken = (text) => text.replace(/\s*\/.*$/, '').trim() || text

export async function speak(fullText, code) {
  const text = spoken(fullText)
  stopSpeaking()

  if (window.speechSynthesis) {
    const voice = findVoice(await loadVoices(), code)

    if (voice) {
      try {
        await speakOnDevice(text, voice)
        return
      } catch {
        /* fall through to the online voice */
      }
    }
  }

  await speakOnline(text, code)
}
