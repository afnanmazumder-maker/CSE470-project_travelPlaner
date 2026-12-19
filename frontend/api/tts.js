import { AUDIO_CACHE, synthesize } from '../tts/core.js'

// Vercel serves this as /api/tts.
export default async function handler(req, res) {
  try {
    const { audio, contentType } = await synthesize(req.query.text, req.query.lang, process.env)

    res.setHeader('Content-Type', contentType)
    res.setHeader('Cache-Control', AUDIO_CACHE)
    res.status(200).send(audio)
  } catch (err) {
    res.status(err.status ?? 502).send(err.message)
  }
}
