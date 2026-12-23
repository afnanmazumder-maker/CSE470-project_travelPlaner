import { formatDate } from '../format'

const SOURCE_LABEL = { forecast: 'Forecast', climate: 'Typical' }

// "Weather and best time to visit": a line per trip day, bad-weather days flagged with indoor ideas.
export default function WeatherPanel({ days, destinations, unavailable, loading, onRetry }) {
  const showDestination = destinations.length > 1

  return (
    <section className="mt-6 rounded-xl bg-white p-4 shadow" aria-live="polite">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-semibold">Weather and best time to visit</h2>
        <span className="text-xs text-gray-500">Data from Open-Meteo</span>
      </div>

      {loading ? (
        <div className="mt-3 space-y-2" aria-hidden="true">
          <div className="skeleton h-9 rounded-lg" />
          <div className="skeleton h-9 rounded-lg" />
        </div>
      ) : (
        <>
          {destinations.map((d) =>
            d.advice ? (
              <p key={d.name} className="mt-3 text-sm text-gray-700">
                <span className="font-medium">{d.name}:</span> {d.advice}
              </p>
            ) : null,
          )}

          {days.length > 0 && (
            <ul className="mt-3 space-y-2">
              {days.map((d) => (
                <li
                  key={d.day_number}
                  className={`rounded-lg border px-3 py-2 text-sm ${d.bad_weather ? 'border-amber-300 bg-amber-50' : ''}`}
                >
                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span className="font-medium">
                      Day {d.day_number} · {formatDate(d.date)}
                      {showDestination && ` · ${d.destination}`}
                    </span>
                    {d.source === null ? (
                      <span className="text-gray-500">No weather data</span>
                    ) : (
                      <>
                        <span>{d.summary}</span>
                        <span>{Math.round(d.temp_max)}° / {Math.round(d.temp_min)}°C</span>
                        <span>{d.precipitation_mm} mm rain</span>
                        <span className="ml-auto rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">
                          {SOURCE_LABEL[d.source]}
                        </span>
                      </>
                    )}
                  </div>
                  {d.bad_weather && (
                    <p className="mt-1 text-amber-800">
                      ⚠️ {d.reasons.join(', ')}.
                      {d.indoor_alternatives.length > 0 &&
                        ` Indoor ideas: ${d.indoor_alternatives.map((a) => a.name).join(', ')}.`}
                    </p>
                  )}
                </li>
              ))}
            </ul>
          )}

          {days.some((d) => d.source === 'climate') && (
            <p className="mt-3 text-xs text-gray-500">
              Forecasts only reach 15 days ahead. "Typical" is last year's weather around the same date.
            </p>
          )}

          {unavailable && (
            <p className="mt-3 flex flex-wrap items-center gap-3 rounded bg-amber-50 p-2 text-sm text-amber-800">
              Weather data could not be loaded right now.
              <button type="button" className="rounded border border-amber-300 px-2 py-0.5 hover:bg-amber-100" onClick={onRetry}>
                Try again
              </button>
            </p>
          )}
        </>
      )}
    </section>
  )
}
