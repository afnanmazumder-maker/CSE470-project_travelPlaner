// R10: display helpers for stay quotes (cancellation, payment and dates).
import { money } from './format'
import { dayTime } from './travelFormat'

export function cancellationText(quote) {
  if (quote.cancellation === 'free_until') return `Free cancellation until ${dayTime(quote.cancellation_deadline)}`
  if (quote.cancellation === 'no_longer_free') return 'Free cancellation has ended for these dates'
  return 'Non-refundable'
}

export function cancellationTone(quote) {
  if (quote.cancellation === 'free_until') return 'text-green-700'
  return 'text-red-700'
}

export function paymentText(quote) {
  return quote.pay_at_property
    ? `Pay at the property (${dayTime(quote.payment_due_at)})`
    : `Pay by ${dayTime(quote.payment_due_at)}`
}

export function roomsText(quote) {
  const rooms = `${quote.rooms} ${quote.rooms === 1 ? 'room' : 'rooms'}`
  const nights = `${quote.nights} ${quote.nights === 1 ? 'night' : 'nights'}`
  return `${rooms} × ${nights} × ${money(quote.price_per_night)}`
}

export const HIGHLIGHTS = {
  cheapest: 'Cheapest',
  best_rated: 'Best rated',
  closest: 'Closest to centre',
  most_amenities: 'Most amenities',
}
