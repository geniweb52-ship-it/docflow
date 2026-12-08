import { NavLink } from 'react-router'
import { cn } from '@/lib/utils'

const LINKS = [
  { to: '/admin/utilisateurs', label: 'Utilisateurs et rôles' },
  { to: '/admin/referentiels', label: 'Référentiels' },
]

/** Sous-navigation de l'administration fonctionnelle. */
export function AdminNav() {
  return (
    <nav aria-label="Administration" className="mb-6 flex gap-1 border-b border-line">
      {LINKS.map((l) => (
        <NavLink
          key={l.to}
          to={l.to}
          className={({ isActive }) => cn('-mb-px border-b-2 px-4 py-2 text-sm font-medium', isActive ? 'border-brand text-brand' : 'border-transparent text-ink-3 hover:text-ink')}
        >
          {l.label}
        </NavLink>
      ))}
    </nav>
  )
}
