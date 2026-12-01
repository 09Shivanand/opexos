/** OpExOS mark: a measuring gauge — measurement is where operational excellence starts. */
export function LogoMark({ className = 'size-7' }: { className?: string }) {
  return (
    <svg viewBox="0 0 32 32" className={`${className} shrink-0`} aria-hidden>
      <rect width="32" height="32" rx="7" fill="var(--primary)" />
      <path d="M9.99 23.01 A8.5 8.5 0 1 1 22.01 23.01" fill="none" stroke="#fff" strokeWidth="2.75" strokeLinecap="round" />
      <path d="M16 17 L20.6 12.4" stroke="#5EEAD4" strokeWidth="2.75" strokeLinecap="round" />
      <circle cx="16" cy="17" r="2.1" fill="#fff" />
    </svg>
  )
}
