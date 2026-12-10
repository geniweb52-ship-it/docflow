import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronDown, ChevronRight, Pencil, Plus } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useSearchParams } from 'react-router'
import { PageHeader, DescriptionList } from '@/components/PageHeader'
import { PermissionGate } from '@/components/PermissionGate'
import { ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label } from '@/components/ui/input'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import type { Location } from '@/lib/api/types'
import { applyApiErrors } from '@/lib/forms'
import { cn } from '@/lib/utils'
import { CHILD_TYPE, fillPct, LOCATION_TYPE_LABELS, locationsQuery } from './locationsApi'
import { locationSchema } from './schemas'

/** Arborescence du Store : site → tablette, taux de remplissage, création et édition (PHY-001). */
export default function LocationsPage() {
  const query = useQuery(locationsQuery)
  const [sp, setSp] = useSearchParams()
  const all = useMemo(() => query.data ?? [], [query.data])
  const byId = useMemo(() => new Map(all.map((l) => [l.id, l])), [all])
  const childrenOf = useMemo(() => {
    const m = new Map<string | null, Location[]>()
    for (const l of all) m.set(l.parent_id, [...(m.get(l.parent_id) ?? []), l])
    return m
  }, [all])

  const selectedId = sp.get('focus') ?? (all.find((l) => l.type === 'zone') ?? all[0])?.id ?? ''
  const selected = byId.get(selectedId)
  const ancestors = useMemo(() => {
    const out = new Set<string>()
    let cur = selected
    while (cur?.parent_id) {
      out.add(cur.parent_id)
      cur = byId.get(cur.parent_id)
    }
    return out
  }, [selected, byId])
  // Ouverts / fermés explicitement ; par défaut, les ancêtres de la sélection et le premier niveau sont ouverts
  const [open, setOpen] = useState<Set<string>>(new Set())
  const [closed, setClosed] = useState<Set<string>>(new Set())
  const isOpen = (id: string, depth = 9) => !closed.has(id) && (open.has(id) || ancestors.has(id) || depth < 1)
  const toggle = (id: string, depth: number) => {
    const wasOpen = isOpen(id, depth)
    setOpen((s) => {
      const n = new Set(s)
      if (wasOpen) n.delete(id)
      else n.add(id)
      return n
    })
    setClosed((s) => {
      const n = new Set(s)
      if (wasOpen) n.add(id)
      else n.delete(id)
      return n
    })
  }
  const select = (id: string) => setSp({ focus: id }, { replace: true })

  const [dialog, setDialog] = useState<{ mode: 'create' | 'edit'; target: Location | null } | null>(null)
  const addSite = (
    <PermissionGate permission="location.manage">
      <Button size="sm" variant="outline" onClick={() => setDialog({ mode: 'create', target: null })}>
        <Plus /> Ajouter un site
      </Button>
    </PermissionGate>
  )

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader title="Emplacements" subtitle="Arborescence du Store, de l’usine jusqu’à la tablette." />
      {query.isPending ? (
        <Loading />
      ) : query.isError ? (
        <ErrorState error={query.error} onRetry={() => void query.refetch()} />
      ) : (
        <div className="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
          <Card aria-labelledby="tree-title" className="self-start">
            <CardHeader titleId="tree-title" title="Arborescence" action={all.length > 0 ? addSite : undefined} />
            {all.length === 0 && (
              <div className="space-y-3 px-5 pb-5 text-sm text-ink-3">
                <p>Aucun emplacement pour l’instant. Commencez par créer un site (ex. : l’usine), puis ajoutez-y locaux, zones, rayonnages, travées et tablettes.</p>
                {addSite}
              </div>
            )}
            <ul role="tree" aria-label="Emplacements" className="max-h-[70vh] overflow-y-auto px-3 pb-4">
              {(childrenOf.get(null) ?? []).map((l) => (
                <TreeNode key={l.id} node={l} depth={0} childrenOf={childrenOf} isOpen={isOpen} toggle={toggle} selectedId={selectedId} onSelect={select} />
              ))}
            </ul>
          </Card>

          {selected && (
            <div className="min-w-0 space-y-6">
              <Card aria-labelledby="loc-detail">
                <CardHeader
                  titleId="loc-detail"
                  title={`${LOCATION_TYPE_LABELS[selected.type]} · ${selected.label}`}
                  action={
                    <PermissionGate permission="location.manage">
                      <div className="flex gap-2">
                        <Button variant="outline" size="sm" onClick={() => setDialog({ mode: 'edit', target: selected })}>
                          <Pencil /> Modifier
                        </Button>
                        {CHILD_TYPE[selected.type] && (
                          <Button size="sm" onClick={() => setDialog({ mode: 'create', target: selected })}>
                            <Plus /> Ajouter : {LOCATION_TYPE_LABELS[CHILD_TYPE[selected.type]!].toLowerCase()}
                          </Button>
                        )}
                      </div>
                    </PermissionGate>
                  }
                />
                <DescriptionList
                  items={[
                    { label: 'Code', value: <span className="ref">{selected.code}</span> },
                    { label: 'Chemin', value: selected.path_label },
                    { label: 'Boîtes', value: selected.boxes_count },
                    { label: 'Capacité (boîtes)', value: selected.capacity ?? '—' },
                    { label: 'Remplissage', value: <FillBar loc={selected} /> },
                    {
                      label: 'Voir les boîtes',
                      value: (
                        <Link to={`/archives/boites?location=${selected.id}`} className="text-brand hover:underline">
                          Liste des boîtes de cet emplacement
                        </Link>
                      ),
                    },
                  ]}
                />
              </Card>

              {(childrenOf.get(selected.id) ?? []).length > 0 && (
                <Card aria-labelledby="children-title">
                  <CardHeader titleId="children-title" title={`Contenu (${(childrenOf.get(selected.id) ?? []).length})`} />
                  <ul className="grid gap-3 px-5 pb-5 sm:grid-cols-2 xl:grid-cols-3">
                    {(childrenOf.get(selected.id) ?? []).map((c) => (
                      <li key={c.id}>
                        <button type="button" onClick={() => select(c.id)} className="w-full rounded-md border border-line p-3 text-left hover:border-line-strong hover:bg-paper-hover">
                          <div className="flex justify-between gap-2">
                            <span className="font-medium">{c.label}</span>
                            <span className="ref text-ink-3">{c.code}</span>
                          </div>
                          <div className="mt-2">
                            <FillBar loc={c} />
                          </div>
                          <div className="mt-1 text-xs text-ink-3">{c.boxes_count} boîtes</div>
                        </button>
                      </li>
                    ))}
                  </ul>
                </Card>
              )}
            </div>
          )}
        </div>
      )}
      {dialog && <LocationDialog key={`${dialog.mode}-${dialog.target?.id ?? 'root'}`} {...dialog} onClose={() => setDialog(null)} onCreated={select} />}
    </div>
  )
}

function FillBar({ loc }: { loc: Location }) {
  const pct = fillPct(loc)
  if (pct === null) return <span className="text-ink-3">—</span>
  return (
    <div className="flex items-center gap-2">
      <div className="h-1.5 flex-1 rounded-full bg-paper-hover" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label={`Remplissage ${loc.label}`}>
        <div className={cn('h-full rounded-full bg-ink', pct >= 90 && 'bg-danger', pct >= 75 && pct < 90 && 'bg-warning')} style={{ width: `${pct}%` }} />
      </div>
      <span className="w-10 text-right text-xs tabular-nums">{pct} %</span>
    </div>
  )
}

function TreeNode({
  node,
  depth,
  childrenOf,
  isOpen,
  toggle,
  selectedId,
  onSelect,
}: {
  node: Location
  depth: number
  childrenOf: Map<string | null, Location[]>
  isOpen: (id: string, depth?: number) => boolean
  toggle: (id: string, depth: number) => void
  selectedId: string
  onSelect: (id: string) => void
}) {
  const children = childrenOf.get(node.id) ?? []
  const expanded = isOpen(node.id, depth)
  const pct = fillPct(node)
  return (
    <li role="treeitem" aria-expanded={children.length ? expanded : undefined} aria-selected={node.id === selectedId}>
      <div className={cn('flex items-center gap-1 rounded-md pr-2 text-sm', node.id === selectedId ? 'bg-brand-soft text-brand' : 'hover:bg-paper-hover')} style={{ paddingLeft: depth * 14 }}>
        {children.length ? (
          <button type="button" onClick={() => toggle(node.id, depth)} className="rounded p-1 text-ink-3 hover:text-ink" aria-label={expanded ? `Replier ${node.label}` : `Déplier ${node.label}`}>
            {expanded ? <ChevronDown className="size-3.5" /> : <ChevronRight className="size-3.5" />}
          </button>
        ) : (
          <span className="w-[1.375rem]" />
        )}
        <button type="button" onClick={() => onSelect(node.id)} className="flex flex-1 items-center justify-between gap-2 py-1.5 text-left">
          <span className={cn(node.id === selectedId && 'font-medium')}>{node.label}</span>
          {pct !== null && <span className={cn('text-xs tabular-nums', pct >= 90 ? 'text-danger' : 'text-ink-3')}>{pct} %</span>}
        </button>
      </div>
      {expanded && children.length > 0 && (
        <ul role="group">
          {children.map((c) => (
            <TreeNode key={c.id} node={c} depth={depth + 1} childrenOf={childrenOf} isOpen={isOpen} toggle={toggle} selectedId={selectedId} onSelect={onSelect} />
          ))}
        </ul>
      )}
    </li>
  )
}

/** `target` : parent du niveau à créer (null = nouveau site) ou emplacement à modifier. */
function LocationDialog({ mode, target, onClose, onCreated }: { mode: 'create' | 'edit'; target: Location | null; onClose: () => void; onCreated: (id: string) => void }) {
  const qc = useQueryClient()
  const childType: Location['type'] = mode === 'create' ? (target ? CHILD_TYPE[target.type]! : 'site') : target!.type
  const withCapacity = childType === 'tablette'
  const minCapacity = mode === 'edit' ? target?.occupied : undefined
  const schema = useMemo(() => locationSchema({ withCode: mode === 'create', withCapacity, minCapacity }), [mode, withCapacity, minCapacity])
  type Form = { label: string; code?: string; capacity?: unknown }
  const { register, handleSubmit, setError, formState } = useForm<Form>({
    resolver: zodResolver(schema) as never,
    defaultValues: { label: mode === 'edit' ? target!.label : '', code: '', capacity: mode === 'edit' ? (target!.capacity ?? '') : 8 },
  })
  const fe = formState.errors
  const m = useMutation({
    mutationFn: (v: Form) =>
      mode === 'create'
        ? api.post<{ data: Location }>('/locations', { parent_id: target?.id ?? null, label: v.label, code: v.code, capacity: withCapacity ? v.capacity : null })
        : api.patch<{ data: Location }>(`/locations/${target!.id}`, { label: v.label, ...(withCapacity && { capacity: v.capacity }) }),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: locationsQuery.queryKey })
      toast(mode === 'create' ? `${LOCATION_TYPE_LABELS[childType]} ${r.data.code} créé(e).` : 'Emplacement mis à jour.')
      if (mode === 'create') onCreated(r.data.id)
      onClose()
    },
    onError: (err) => applyApiErrors(err, setError),
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent
        title={mode === 'create' ? `Nouveau niveau : ${LOCATION_TYPE_LABELS[childType].toLowerCase()}` : `Modifier ${target!.code}`}
        description={mode === 'create' ? (target ? `Sous ${target.path_label}` : 'Premier niveau de l’arborescence (ex. : usine, bâtiment).') : target!.path_label}
      >
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => m.mutate(v))}>
          <div>
            <Label htmlFor="loc-label">Libellé</Label>
            <Input id="loc-label" className="mt-1 h-11" aria-invalid={!!fe.label} aria-describedby="loc-label-err" placeholder={childType === 'tablette' ? 'T5' : childType === 'rayonnage' ? 'R07' : ''} {...register('label')} />
            <FieldError id="loc-label-err" message={fe.label?.message} />
          </div>
          {mode === 'create' && (
            <div>
              <Label htmlFor="loc-code">Code unique (imprimé sur l’étiquette)</Label>
              <Input id="loc-code" className="ref mt-1 h-11 uppercase" aria-invalid={!!fe.code} aria-describedby="loc-code-err" placeholder={target ? `${target.code}-…` : 'USINE'} {...register('code')} />
              <FieldError id="loc-code-err" message={fe.code?.message} />
            </div>
          )}
          {withCapacity && (
            <div>
              <Label htmlFor="loc-cap">Capacité (nombre de boîtes)</Label>
              <Input id="loc-cap" type="number" min={1} max={50} className="mt-1 h-11 w-32" aria-invalid={!!fe.capacity} aria-describedby="loc-cap-err" {...register('capacity')} />
              <FieldError id="loc-cap-err" message={fe.capacity?.message} />
            </div>
          )}
          {m.isError && !Object.keys(fe).length && <p className="text-sm text-danger">{errorMessage(m.error)}</p>}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={m.isPending}>
              Enregistrer
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
