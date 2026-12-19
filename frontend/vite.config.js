import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// Serves /api/tts while developing, with the same code the Netlify and Vercel functions run.
function ttsDevServer(env) {
  return {
    name: 'voyenta-tts-dev',
    configureServer(server) {
      server.middlewares.use('/api/tts', async (req, res) => {
        const params = new URL(req.url, 'http://localhost').searchParams

        try {
          const { AUDIO_CACHE, synthesize } = await import('./tts/core.js')
          const { audio, contentType } = await synthesize(params.get('text'), params.get('lang'), env)

          res.setHeader('Content-Type', contentType)
          res.setHeader('Cache-Control', AUDIO_CACHE)
          res.end(audio)
        } catch (err) {
          res.statusCode = err.status ?? 502
          res.end(err.message)
        }
      })
    },
  }
}

export default defineConfig(({ mode }) => ({
  plugins: [react(), tailwindcss(), ttsDevServer(loadEnv(mode, process.cwd(), ''))],
}))
