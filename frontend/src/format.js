export function money(amount) {
  return '$' + Number(amount).toLocaleString('en-US', { maximumFractionDigits: 2 })
}

// "2026-12-19" -> "Dec 19, 2026". Built from the parts so the time zone cannot shift the day.
export function formatDate(iso) {
  if (!iso) return ''
  const [year, month, day] = iso.split('-').map(Number)
  return new Date(year, month - 1, day).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
}

export function dateRange(trip) {
  return trip.start_date && trip.end_date
    ? `${formatDate(trip.start_date)} – ${formatDate(trip.end_date)}`
    : 'No dates yet'
}
