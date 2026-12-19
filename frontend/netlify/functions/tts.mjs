import { AUDIO_CACHE, synthesize } from '../../tts/core.js'

// Reached as /api/tts (see the redirect in netlify.toml).
export default async (request) => {
  const params = new URL(request.url).searchParams

  try {
    const { audio, contentType } = await synthesize(params.get('text'), params.get('lang'), process.env)

    return new Response(audio, {
      headers: {
        'Content-Type': contentType,
        'Cache-Control': AUDIO_CACHE,
        'Netlify-CDN-Cache-Control': 'public, max-age=31536000, durable',
      },
    })
  } catch (err) {
    return new Response(err.message, { status: err.status ?? 502 })
  }
}
