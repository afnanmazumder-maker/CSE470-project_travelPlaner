import { formatDate } from '../format'

// "Public holidays during your trip". Clicking a holiday jumps to that day of the itinerary.
export default function HolidayPanel({ holidays, unavailable, loading, canJump, onJump, onRetry }) {
  return (
    <section className="mt-6 rounded-xl bg-white p-4 shadow" aria-live="polite">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-semibold">Public holidays during your trip</h2>
        <span className="text-xs text-gray-500">Data from Nager.Date</span>
      </div>

      {loading ? (
        <div className="mt-3 space-y-2" aria-hidden="true">
          <div className="skeleton h-9 rounded-lg" />
          <div className="skeleton h-9 rounded-lg" />
        </div>
      ) : (
        <>
          {holidays.length === 0 && !unavailable && (
            <p className="mt-2 text-sm text-gray-600">No public holidays fall on your trip dates.</p>
          )}

          {holidays.length > 0 && (
            <ul className="mt-3 space-y-2">
              {holidays.map((h) => (
                <li key={`${h.country_code}-${h.date}-${h.name}`}>
                  <button
                    type="button"
                    disabled={!canJump}
                    onClick={() => onJump(h.day_number)}
                    className="flex w-full flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-3 py-2 text-left text-sm hover:bg-blue-50 disabled:cursor-default disabled:hover:bg-transparent"
                  >
                    <span aria-hidden="true">🎉</span>
                    <span className="font-medium">{formatDate(h.date)}</span>
                    <span>
                      {h.name}
                      {h.local_name && h.local_name !== h.name && <span className="text-gray-500"> ({h.local_name})</span>}
                    </span>
                    <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{h.country}</span>
                    {!h.nationwide && <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">Some regions only</span>}
                    <span className="ml-auto text-xs text-blue-700">Day {h.day_number}{canJump ? ' →' : ''}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}

          {holidays.length > 0 && (
            <p className="mt-3 text-xs text-gray-500">
              Shops, museums and transport can close or run less often on public holidays.
              {canJump ? ' Click a holiday to jump to that day.' : ' Generate an itinerary to plan around them.'}
            </p>
          )}

          {unavailable && (
            <p className="mt-3 flex flex-wrap items-center gap-3 rounded bg-amber-50 p-2 text-sm text-amber-800">
              Holiday data could not be loaded for every country right now.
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
