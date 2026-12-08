import { useId } from 'react'
import { cn } from '@/lib/utils'

/**
 * Emblème DCS DocFlow : classeurs, document au premier plan et trajectoire.
 * Lisible sur fond clair comme sur le bleu nuit du panneau de connexion.
 */
export function BrandEmblem({ className }: { className?: string }) {
  const id = useId()
  const grad = `${id}-grad`
  const swoosh = `${id}-swoosh`
  return (
    <svg viewBox="0 0 120 96" className={cn('shrink-0', className)} aria-hidden>
      <defs>
        <linearGradient id={grad} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#4a9bff" />
          <stop offset="1" stopColor="#0b57d0" />
        </linearGradient>
        <linearGradient id={swoosh} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#0b57d0" />
          <stop offset="1" stopColor="#4a9bff" />
        </linearGradient>
      </defs>
      {/* Classeurs de part et d'autre */}
      <rect x="16" y="22" width="15" height="52" rx="4" fill={`url(#${grad})`} />
      <rect x="20" y="30" width="7" height="3" rx="1.5" fill="#fff" opacity=".85" />
      <rect x="88" y="16" width="15" height="52" rx="4" fill={`url(#${grad})`} />
      <rect x="92" y="24" width="7" height="3" rx="1.5" fill="#fff" opacity=".85" />
      {/* Document arrière */}
      <rect x="44" y="6" width="42" height="58" rx="6" fill={`url(#${grad})`} />
      {/* Document au premier plan, coin replié */}
      <path d="M34 20a6 6 0 0 1 6-6h24l12 12v42a6 6 0 0 1-6 6H40a6 6 0 0 1-6-6z" fill="#fff" stroke="#0b57d0" strokeWidth="3" />
      <path d="M64 14v8a4 4 0 0 0 4 4h8" fill="none" stroke="#0b57d0" strokeWidth="3" strokeLinejoin="round" />
      <g stroke="#0b57d0" strokeWidth="4" strokeLinecap="round">
        <path d="M42 34h16" />
        <path d="M42 44h26" />
        <path d="M42 54h26" />
        <path d="M42 64h18" />
      </g>
      {/* Trajectoire */}
      <path d="M10 56c-6 22 40 36 86 18 14-6 20-16 18-26" fill="none" stroke={`url(#${swoosh})`} strokeWidth="7" strokeLinecap="round" />
    </svg>
  )
}
