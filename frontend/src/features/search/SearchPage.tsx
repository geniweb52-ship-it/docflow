import { useMutation, useQuery } from '@tanstack/react-query'
import { Search, X } from 'lucide-react'
import { useRef, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router'
import { PermissionGate } from '@/components/PermissionGate'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge } from '@/components/StatusBadge'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { toast } from '@/components/toast'
import { errorMessage } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import { formatNumber } from '@/lib/format'
import type { FacetBucket, SearchHit, SearchResponse } from '@/lib/api/types'
import { cn } from '@/lib/utils'
import { FACETS, readSearchParams, searchQuery, writeSearchParams, type FacetKey, type SearchParams } from './api'

const FACET_TITLES: Record<FacetKey, string> = {
  type: 'Type',
  service: 'Service producteur',
  support: 'Support',
  confidentiality: 'Confidentialité',
  status: 'Statut',
  location: 'Emplacement',
  author: 'Auteur',
}

export default function SearchPage() {
  const [sp, setSp] = useSearchParams()
  const params = readSearchParams(sp)
  const [draft, setDraft] = useState(params.q)
  const inputRef = useRef<HTMLInputElement>(null)
  const enabled = params.q.length > 0 || hasFilters(params)
  const query = useQuery({ ...searchQuery(params), enabled })

  // Resynchronise le champ si l'URL change (navigation, barre supérieure)
  const [syncedQ, setSyncedQ] = useState(params.q)
  if (syncedQ !== params.q) {
    setSyncedQ(params.q)
    setDraft(params.q)
  }

  function update(patch: Partial<SearchParams>) {
    setSp(writeSearchParams({ ...params, page: 1, ...patch }))
  }

  function submit(e: FormEvent) {
    e.preventDefault()
    update({ q: draft.trim() })
  }

  function toggle(facet: FacetKey, value: string) {
    const list = params[facet]
    update({ [facet]: list.includes(value) ? list.filter((v) => v !== value) : [...list, value] })
  }

  const facets = query.data?.meta.facets
  const chips = activeChips(params, facets)

  return (
    <div className="mx-auto max-w-7xl">
      <h1 className="mb-5 text-title font-semibold tracking-[-0.02em]">Recherche</h1>

      <form role="search" onSubmit={submit} className="flex gap-3">
        <div className="relative flex-1">
          <Search className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
          <input
            ref={inputRef}
            type="search"
            value={draft}
            onChange={(e) => setDraft(e.target.value)}
            aria-label="Termes recherchés"
            placeholder="Intitulé, référence, contenu…"
            className="h-12 w-full rounded-md border-2 border-brand/70 bg-paper-surface pr-4 pl-11 text-[0.95rem] field-focus"
          />
        </div>
        <Button type="submit" size="lg">
          Rechercher
        </Button>
      </form>

      {chips.length > 0 && (
        <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
          <span className="text-ink-3">Filtres actifs :</span>
          {chips.map((c) => (
            <button
              key={c.key}
              type="button"
              onClick={() => update(c.remove)}
              className="inline-flex items-center gap-1 rounded-md border border-line-strong bg-paper-surface px-2.5 py-1 text-[13px] hover:bg-paper-hover"
              aria-label={`Retirer le filtre ${c.label}`}
            >
              {c.label} <X className="size-3" aria-hidden />
            </button>
          ))}
          <button
            type="button"
            className="text-brand hover:underline"
            onClick={() => setSp(writeSearchParams({ ...readSearchParams(new URLSearchParams()), q: params.q }))}
          >
            Tout effacer
          </button>
        </div>
      )}

      <div className="mt-6 grid gap-8 lg:grid-cols-[13rem_minmax(0,1fr)]">
        <aside aria-label="Filtres" className="space-y-6">
          {FACETS.map((f) => (
            <FacetGroup key={f} title={FACET_TITLES[f]} buckets={facets?.[f] ?? []} selected={params[f]} onToggle={(v) => toggle(f, v)} />
          ))}
          <fieldset>
            <legend className="mb-2 eyebrow">Période</legend>
            <div className="flex items-center gap-2 text-sm">
              <YearInput label="De" value={params.from} onCommit={(v) => update({ from: v })} />
              <span aria-hidden>–</span>
              <YearInput label="À" value={params.to} onCommit={(v) => update({ to: v })} />
            </div>
          </fieldset>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" className="size-4 accent-brand" checked={params.ocr} onChange={(e) => update({ ocr: e.target.checked })} />
            Contient du texte OCR
          </label>
          <p className="text-xs leading-relaxed text-ink-3">Seuls les documents de votre périmètre sont comptés et affichés.</p>
        </aside>

        <section aria-live="polite" aria-busy={query.isFetching}>
          {!enabled ? (
            <EmptyState>Saisissez des termes ou choisissez un filtre.</EmptyState>
          ) : query.isPending ? (
            <Loading />
          ) : query.isError ? (
            <ErrorState error={query.error} onRetry={() => void query.refetch()} />
          ) : (
            <Results data={query.data} params={params} onChange={update} dimmed={query.isPlaceholderData} />
          )}
        </section>
      </div>
    </div>
  )
}

function hasFilters(p: SearchParams) {
  return FACETS.some((f) => p[f].length > 0) || !!p.from || !!p.to || p.ocr
}

function activeChips(p: SearchParams, facets?: SearchResponse['meta']['facets']) {
  const chips: { key: string; label: string; remove: Partial<SearchParams> }[] = []
  for (const f of FACETS) {
    for (const v of p[f]) {
      const label = facets?.[f].find((b) => b.value === v)?.label ?? v
      chips.push({ key: `${f}:${v}`, label: `${FACET_TITLES[f].split(' ')[0]} : ${label}`, remove: { [f]: p[f].filter((x) => x !== v) } })
    }
  }
  if (p.from || p.to) chips.push({ key: 'period', label: `${p.from || '…'} – ${p.to || '…'}`, remove: { from: '', to: '' } })
  if (p.ocr) chips.push({ key: 'ocr', label: 'Contient du texte OCR', remove: { ocr: false } })
  return chips
}

function FacetGroup({
  title,
  buckets,
  selected,
  onToggle,
}: {
  title: string
  buckets: FacetBucket[]
  selected: string[]
  onToggle: (v: string) => void
}) {
  if (!buckets.length) return null
  return (
    <fieldset>
      <legend className="mb-2 eyebrow">{title}</legend>
      <ul className="space-y-2">
        {buckets.map((b) => (
          <li key={b.value}>
            <label className="flex cursor-pointer items-center gap-2.5 text-sm">
              <input type="checkbox" className="size-4 accent-brand" checked={selected.includes(b.value)} onChange={() => onToggle(b.value)} />
              <span className="flex-1">{b.label}</span>
              <span className="text-xs text-ink-3 tabular-nums">{b.count}</span>
            </label>
          </li>
        ))}
      </ul>
    </fieldset>
  )
}

function YearInput({ label, value, onCommit }: { label: string; value: string; onCommit: (v: string) => void }) {
  const [v, setV] = useState(value)
  const [synced, setSynced] = useState(value)
  if (synced !== value) {
    setSynced(value)
    setV(value)
  }
  const commit = () => {
    const clean = /^\d{4}$/.test(v) ? v : ''
    if (clean !== value) onCommit(clean)
  }
  return (
    <input
      aria-label={`Année ${label.toLowerCase()}`}
      placeholder={label}
      inputMode="numeric"
      maxLength={4}
      value={v}
      onChange={(e) => setV(e.target.value.replace(/\D/g, ''))}
      onBlur={commit}
      onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), commit())}
      className="h-9 w-20 rounded-md border border-line-strong bg-paper-surface px-2 text-sm field-focus"
    />
  )
}

function Results({
  data,
  params,
  onChange,
  dimmed,
}: {
  data: SearchResponse
  params: SearchParams
  onChange: (p: Partial<SearchParams>) => void
  dimmed: boolean
}) {
  const { meta } = data
  return (
    <div className={cn('transition-opacity', dimmed && 'opacity-60')}>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm">
          <span className="font-semibold">{formatNumber(meta.total)} résultats</span>
          <span className="text-ink-3"> · {(meta.took_ms / 1000).toLocaleString('fr-FR')} s</span>
        </p>
        <div className="flex items-center gap-2 text-sm">
          <label htmlFor="sort" className="text-ink-3">
            Trier par
          </label>
          <Select id="sort" value={params.sort} onChange={(e) => onChange({ sort: e.target.value })}>
            <option value="pertinence">Pertinence</option>
            <option value="-date">Plus récent</option>
            <option value="date">Plus ancien</option>
            <option value="reference">Référence</option>
          </Select>
          <PermissionGate permission="export.run">
            <ExportButton />
          </PermissionGate>
        </div>
      </div>

      {data.data.length === 0 ? (
        <EmptyState>Aucun résultat dans votre périmètre.</EmptyState>
      ) : (
        <ol className="space-y-3">
          {data.data.map((hit) => (
            <li key={hit.id}>
              <Hit hit={hit} />
            </li>
          ))}
        </ol>
      )}

      {meta.last_page > 1 && <Pagination page={meta.page} last={meta.last_page} onPage={(page) => onChange({ page })} />}
    </div>
  )
}

function Hit({ hit }: { hit: SearchHit }) {
  return (
    <article className="relative rounded-lg border border-line bg-paper-surface px-5 py-4 hover:border-line-strong">
      <div className="flex flex-wrap items-center gap-2">
        <Badge>{hit.kind_label}</Badge>
        <ConfidentialityBadge level={hit.confidentiality} />
        <span className="ref text-ink-3">{hit.reference}</span>
      </div>
      <h3 className="mt-1.5 font-semibold">
        <Link to={hit.href} className="after:absolute after:inset-0 hover:underline">
          {hit.title}
        </Link>
      </h3>
      <p className="mt-1 text-sm text-ink-2">
        {hit.snippet.map((s, i) =>
          s.match ? (
            <mark key={i} className="rounded-sm bg-mark px-0.5 text-ink">
              {s.text}
            </mark>
          ) : (
            <span key={i}>{s.text}</span>
          ),
        )}
      </p>
      <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-3">
        <span>{hit.service}</span>
        <span>{hit.date_label}</span>
        <span>{hit.support_label}</span>
      </p>
    </article>
  )
}

function Pagination({ page, last, onPage }: { page: number; last: number; onPage: (p: number) => void }) {
  const pages = new Set([1, page - 1, page, page + 1, last].filter((p) => p >= 1 && p <= last))
  const sorted = [...pages].sort((a, b) => a - b)
  return (
    <nav aria-label="Pagination" className="mt-6 flex justify-center gap-2">
      {sorted.map((p, i) => (
        <span key={p} className="flex items-center gap-2">
          {i > 0 && p - sorted[i - 1]! > 1 && <span className="text-ink-3">…</span>}
          <button
            type="button"
            onClick={() => onPage(p)}
            aria-current={p === page ? 'page' : undefined}
            className={cn(
              'size-8 rounded-md border text-sm tabular-nums max-sm:size-11',
              p === page ? 'border-ink bg-ink text-white' : 'border-line-strong bg-paper-surface hover:bg-paper-hover',
            )}
          >
            {p}
          </button>
        </span>
      ))}
    </nav>
  )
}

/** Export CSV ou XLSX des résultats (mêmes critères que l'écran, périmètre appliqué côté serveur). */
function ExportButton() {
  const [sp] = useSearchParams()
  const m = useMutation({
    mutationFn: (format: ExportFormat) => {
      // Toutes les valeurs cochées de chaque facette (Object.fromEntries n'en garderait qu'une)
      const { page: _page, ocr, sort, ...p } = readSearchParams(sp)
      return downloadFile('/reports/search/export', { query: { ...p, ocr: ocr ? 1 : undefined, sort: sort === 'pertinence' ? undefined : sort, format }, filename: `recherche.${format}` })
    },
    onSuccess: () => toast('Export terminé.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  return (
    <ExportMenu pending={m.isPending} onExport={(format) => m.mutate(format)} />
  )
}
