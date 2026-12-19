// The traveler's photo, or their initials on a coloured circle when there is no photo.
export default function Avatar({ user, size = 32, className = '' }) {
  const initials = (user?.name || '?')
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word[0])
    .join('')
    .toUpperCase()

  const box = { width: size, height: size }

  if (user?.avatar_url) {
    return <img src={user.avatar_url} alt="" style={box} className={`shrink-0 rounded-full object-cover ${className}`} />
  }

  return (
    <span
      aria-hidden="true"
      style={{ ...box, fontSize: size * 0.4 }}
      className={`inline-flex shrink-0 items-center justify-center rounded-full bg-blue-600 font-semibold text-white ${className}`}
    >
      {initials}
    </span>
  )
}
