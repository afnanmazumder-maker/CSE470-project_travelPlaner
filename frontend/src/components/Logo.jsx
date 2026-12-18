// Small compass-in-a-circle mark used in the header and auth pages.
export default function Logo({ size = 28 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <defs>
        <linearGradient id="vg" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#43a6c2" />
          <stop offset="1" stopColor="#145a73" />
        </linearGradient>
      </defs>
      <circle cx="16" cy="16" r="15" fill="url(#vg)" />
      <path d="M16 6l3.2 8.4L26 16l-6.8 1.6L16 26l-3.2-8.4L6 16l6.8-1.6z" fill="#fff" opacity=".95" />
      <circle cx="16" cy="16" r="2" fill="#ff7a59" />
    </svg>
  )
}
