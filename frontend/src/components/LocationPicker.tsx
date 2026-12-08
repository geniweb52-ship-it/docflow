import { useQuery } from '@tanstack/react-query'
import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { fillPct, LOCATION_TYPE_LABELS, locationsQuery } from '@/features/archives/locationsApi'
import type { Location } from '@/lib/api/types'
import { Input, Select } from './ui/input'

/** Sélection d'une tablette en cascade site → tablette, ou par saisie / scan douchette du code (CDC §4.3). */
export function LocationPicker({ value, onChange, invalid }: { value: string; onChange: (id: string) => void; invalid?: boolean }) {
  const { t } = useTranslation()
  const { data: all = [], isPending } = useQuery(locationsQuery)
  const byId = useMemo(() => new Map(all.map((l) => [l.id, l])), [all])

  // Chaîne des ancêtres de la valeur courante
  const chain = useMemo(() => {
    const out: Location[] = []
    let cur = byId.get(value)
    while (cur) {
      out.unshift(cur)
      cur = cur.parent_id ? byId.get(cur.parent_id) : undefined
    }
    return out
  }, [byId, value])

  const [partial, setPartial] = useState<string[]>([])
  const path = chain.length ? chain.map((l) => l.id) : partial
  const [code, setCode] = useState('')
  const [codeError, setCodeError] = useState<string | null>(null)

  const levels: { type: Location['type']; options: Location[]; selected: string }[] = []
  let parent: string | null = null
  for (let depth = 0; depth < 6; depth++) {
    const options = all.filter((l) => l.parent_id === parent)
    if (!options.length) break
    const selected = path[depth] ?? ''
    levels.push({ type: options[0]!.type, options, selected })
    if (!selected) break
    parent = selected
  }

  function pick(depth: number, id: string) {
    const next = [...path.slice(0, depth), ...(id ? [id] : [])]
    const loc = byId.get(id)
    if (loc?.type === 'tablette') {
      onChange(id)
    } else {
      onChange('')
      setPartial(next)
    }
  }

  function applyCode() {
    const c = code.trim().toUpperCase()
    const loc = all.find((l) => l.type === 'tablette' && (l.code === c || `LOC-${l.code}` === c))
    if (loc) {
      setCodeError(null)
      onChange(loc.id)
      setCode('')
    } else setCodeError(t('locationPicker.unknownCode'))
  }

  if (isPending) return <p className="text-sm text-ink-3">{t('locationPicker.loading')}</p>

  return (
    <div className="space-y-2">
      <div className="grid gap-2 sm:grid-cols-3">
        {levels.map((lvl, depth) => (
          <Select
            key={depth}
            aria-label={LOCATION_TYPE_LABELS[lvl.type]}
            aria-invalid={invalid}
            value={lvl.selected}
            onChange={(e) => pick(depth, e.target.value)}
          >
            <option value="">{LOCATION_TYPE_LABELS[lvl.type]}…</option>
            {lvl.options.map((o) => {
              const pct = fillPct(o)
              const full = o.type === 'tablette' && pct !== null && pct >= 100
              return (
                <option key={o.id} value={o.id} disabled={full}>
                  {o.label}
                  {pct !== null ? ` · ${pct} %` : ''}
                  {full ? t('locationPicker.full') : ''}
                </option>
              )
            })}
          </Select>
        ))}
      </div>
      <div className="flex items-center gap-2">
        <Input
          aria-label={t('locationPicker.codeLabel')}
          placeholder={t('locationPicker.codePlaceholder')}
          value={code}
          onChange={(e) => setCode(e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), applyCode())}
          onBlur={() => code && applyCode()}
          className="ref h-10"
        />
      </div>
      {codeError && <p className="text-sm text-danger">{codeError}</p>}
      {value && byId.get(value) && <p className="text-sm text-success">{t('locationPicker.chosen', { path: byId.get(value)!.path_label })}</p>}
    </div>
  )
}
