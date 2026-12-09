import { cn } from '@/lib/utils'

export function LogoMark({ className, inverted = false }: { className?: string; inverted?: boolean }) {
  return (
    <span
      aria-hidden
      className={cn(
        'flex size-9 shrink-0 items-center justify-center rounded-lg',
        inverted ? 'bg-paper text-ink' : 'bg-gradient-to-br from-brand-scan to-brand text-white shadow-button',
        className,
      )}
    >
      <svg viewBox="0 0 20 20" className="size-5" fill="none">
        <rect x="3" y="4" width="14" height="5" rx="1.2" fill="currentColor" />
        <rect x="3.9" y="11" width="12.2" height="5" rx="1.2" stroke="currentColor" strokeWidth="1.8" />
      </svg>
    </span>
  )
}
