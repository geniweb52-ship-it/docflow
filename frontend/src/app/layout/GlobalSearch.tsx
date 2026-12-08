import { Search } from 'lucide-react'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { cn } from '@/lib/utils'

/**
 * Champ de recherche globale (barre latérale sur ordinateur, barre supérieure sur mobile).
 * Raccourci Ctrl+K / ⌘K : donne le focus au champ visible (CDC §4.1).
 */
export function GlobalSearch({ className, onSubmitted }: { className?: string; onSubmitted?: () => void }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const inputRef = useRef<HTMLInputElement>(null)
  const [q, setQ] = useState('')

  useEffect(() => {
    function onKey(e: KeyboardEvent) {
      const el = inputRef.current
      if (!el || el.offsetParent === null) return
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault()
        el.focus()
        el.select()
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  function submit(e: FormEvent) {
    e.preventDefault()
    const query = q.trim()
    navigate(query ? `/recherche?q=${encodeURIComponent(query)}` : '/recherche')
    inputRef.current?.blur()
    onSubmitted?.()
  }

  return (
    <form role="search" onSubmit={submit} className={cn('relative', className)}>
      <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
      <input
        ref={inputRef}
        type="search"
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder={t('topbar.searchShort')}
        aria-label={t('topbar.search')}
        className="field-focus h-11 w-full rounded-md border border-line-strong bg-paper-surface pr-14 pl-8 text-sm text-ink placeholder:text-ink-3"
      />
      <kbd className="pointer-events-none absolute top-1/2 right-2 hidden -translate-y-1/2 rounded border border-line px-1 font-sans text-[11px] text-ink-3 sm:block">
        {t('topbar.searchShortcut')}
      </kbd>
    </form>
  )
}
