import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronDown, ChevronRight, History, Pencil, Plus, Power, Trash2 } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { useFieldArray, useForm, type FieldValues, type UseFormRegisterReturn, type UseFormReturn } from 'react-hook-form'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { PageHeader } from '@/components/PageHeader'
import { ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge } from '@/components/StatusBadge'
import { Tabs } from '@/components/Tabs'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select, Textarea } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { classificationQuery, confidentialityQuery, documentTypesQuery, servicesQuery } from '@/features/common/referentials'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { ClassificationNode, DocumentType, RetentionRule, Service } from '@/lib/api/types'
import { applyApiErrors } from '@/lib/forms'
import { formatDate, formatDateTime } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'
import { AdminNav } from './AdminNav'
import {
  classificationEditSchema,
  classificationSchema,
  documentTypeSchema,
  retentionRuleSchema,
  serviceEditSchema,
  serviceSchema,
  slug,
  type ClassificationEditForm,
  type ClassificationForm,
  type DocumentTypeForm,
  type RetentionRuleForm,
  type ServiceEditForm,
  type ServiceForm,
} from './schemas'

type Tab = 'services' | 'classement' | 'types' | 'confidentialite' | 'conservation'

/** Segment d'URL de l'historique côté API (GET /admin/history/{type}/{id}). */
type HistoryType = 'services' | 'document-types' | 'classification' | 'retention-rules'

const DISPOSITIONS: Record<RetentionRule['final_disposition'], string> = { elimination: 'Élimination', conservation: 'Conservation définitive', tri: 'Tri' }

/**
 * Référentiels (CDC §4.2, §4.13, GEN-005) : services, plan de classement, types documentaires, niveaux, règles.
 * Les codes ne changent jamais ; rien n'est supprimé (un élément désactivé n'est plus proposé à la saisie) ;
 * chaque modification est journalisée et consultable dans l'historique de l'élément.
 */
export default function ReferentialsPage() {
  const { values, set } = useUrlState(['tab'] as const, { tab: 'services' })
  const tab = values.tab as Tab
  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader title="Administration" subtitle="Référentiels partagés. Toute modification est versionnée et tracée." />
      <AdminNav />
      <Tabs
        label="Référentiels"
        value={tab}
        onChange={(k) => set({ tab: k })}
        tabs={[
          { key: 'services', label: 'Services' },
          { key: 'classement', label: 'Plan de classement' },
          { key: 'types', label: 'Types documentaires' },
          { key: 'confidentialite', label: 'Confidentialité' },
          { key: 'conservation', label: 'Règles de conservation' },
        ]}
      />
      {tab === 'services' && <ServicesTab />}
      {tab === 'classement' && <ClassificationTab />}
      {tab === 'types' && <TypesTab />}
      {tab === 'confidentialite' && <ConfidentialityTab />}
      {tab === 'conservation' && <RulesTab />}
    </div>
  )
}

/**
 * Formulaire en dialogue (création ou modification) : validation Zod côté client, puis erreurs de l'API par champ.
 * Le composant appelant n'est monté que lorsque le dialogue est ouvert : le formulaire repart de ses valeurs initiales.
 */
function FormDialog<T extends FieldValues>({
  title,
  onClose,
  submit,
  invalidate,
  form,
  children,
  success,
  submitLabel = 'Créer',
}: {
  title: string
  onClose: () => void
  submit: (v: T) => Promise<unknown>
  invalidate: readonly (readonly unknown[])[]
  form: UseFormReturn<T>
  children: ReactNode
  success: (v: T) => string
  submitLabel?: string
}) {
  const qc = useQueryClient()
  const m = useMutation({
    mutationFn: submit,
    onSuccess: (_, v) => {
      for (const key of invalidate) void qc.invalidateQueries({ queryKey: key })
      toast(success(v))
      onClose()
    },
    onError: (err) => {
      if (!applyApiErrors(err, form.setError)) toast(errorMessage(err), 'error')
    },
  })
  const hasErrors = Object.keys(form.formState.errors).length > 0
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={title} className="max-w-lg">
        <form noValidate onSubmit={form.handleSubmit((v) => m.mutate(v))} className="space-y-4">
          {children}
          {hasErrors && (
            <p role="alert" className="sr-only">
              Le formulaire contient des erreurs.
            </p>
          )}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={m.isPending}>
              {submitLabel}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function TextField({ id, label, error, className, placeholder, type, readOnly, ...reg }: { id: string; label: string; error?: string; className?: string; placeholder?: string; type?: string; readOnly?: boolean } & UseFormRegisterReturn) {
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} type={type} readOnly={readOnly} className={`mt-1 h-11 ${className ?? ''}`} placeholder={placeholder} aria-invalid={!!error} aria-describedby={`${id}-err`} {...reg} />
      <FieldError id={`${id}-err`} message={error} />
    </div>
  )
}

function InactiveBadge({ active }: { active: boolean }) {
  return active ? null : <Badge tone="warning">Désactivé</Badge>
}

/** Désactivation (avec confirmation) ou réactivation d'un élément ; une règle métier refusée par l'API s'affiche telle quelle. */
function useToggleActive(path: string, invalidate: readonly unknown[]) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, active }: { id: string; active: boolean; name: string }) => api.patch(`${path}/${id}`, { active }),
    onSuccess: (_, v) => {
      void qc.invalidateQueries({ queryKey: invalidate })
      toast(v.active ? `${v.name} réactivé.` : `${v.name} désactivé : il n’est plus proposé à la saisie.`)
    },
    onError: (err) => toast((isApiError(err) && err.fieldErrors.active?.[0]) || errorMessage(err), 'error'),
  })
}

/** Boutons d'une ligne : modifier, désactiver / réactiver, historique. */
function RowActions({ name, active, onEdit, onHistory, toggle }: { name: string; active?: boolean; onEdit: () => void; onHistory: () => void; toggle?: { pending: boolean; run: (active: boolean) => void } }) {
  const [confirm, setConfirm] = useState(false)
  return (
    <span className="flex justify-end gap-1">
      <Button variant="ghost" size="sm" aria-label={`Modifier ${name}`} onClick={onEdit}>
        <Pencil />
      </Button>
      {toggle && active !== undefined && (
        <Button variant="ghost" size="sm" aria-label={active ? `Désactiver ${name}` : `Réactiver ${name}`} disabled={toggle.pending} onClick={() => (active ? setConfirm(true) : toggle.run(true))}>
          <Power className={active ? '' : 'text-success'} />
        </Button>
      )}
      <Button variant="ghost" size="sm" aria-label={`Historique — ${name}`} onClick={onHistory}>
        <History />
      </Button>
      {toggle && (
        <ConfirmDialog
          open={confirm}
          onOpenChange={setConfirm}
          title={`Désactiver ${name} ?`}
          description="L’élément ne sera plus proposé à la saisie. Les fiches existantes le conservent et vous pourrez le réactiver."
          confirmLabel="Désactiver"
          danger
          pending={toggle.pending}
          onConfirm={() => {
            setConfirm(false)
            toggle.run(false)
          }}
        />
      )}
    </span>
  )
}

/** Historique d'un élément, tiré du journal d'audit (valeurs avant → après). */
function HistoryDialog({ type, id, name, onClose }: { type: HistoryType; id: string; name: string; onClose: () => void }) {
  const query = useQuery({
    queryKey: ['admin', 'history', type, id],
    queryFn: ({ signal }) => api.get<{ data: { id: string; occurred_at: string; actor: string; action: string; changes: Record<string, string> }[] }>(`/admin/history/${type}/${id}`, undefined, signal).then((r) => r.data),
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Historique — ${name}`} className="max-w-2xl">
        {query.isPending && <Loading />}
        {query.isError && <ErrorState error={query.error} onRetry={() => void query.refetch()} />}
        {query.data && query.data.length === 0 && <p className="text-sm text-ink-3">Aucune modification enregistrée.</p>}
        {query.data && query.data.length > 0 && (
          <ol className="max-h-[60vh] space-y-3 overflow-y-auto">
            {query.data.map((e) => (
              <li key={e.id} className="rounded border border-line p-3 text-sm">
                <p className="font-medium">{e.action}</p>
                <p className="text-xs text-ink-3">
                  {formatDateTime(e.occurred_at)} · {e.actor}
                </p>
                {Object.keys(e.changes).length > 0 && (
                  <dl className="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1">
                    {Object.entries(e.changes).map(([field, change]) => (
                      <div key={field} className="contents">
                        <dt className="text-ink-3">{field}</dt>
                        <dd className="break-words">{change}</dd>
                      </div>
                    ))}
                  </dl>
                )}
              </li>
            ))}
          </ol>
        )}
      </DialogContent>
    </Dialog>
  )
}

type HistoryTarget = { type: HistoryType; id: string; name: string }

// ——— Services ———

function ServicesTab() {
  const query = useQuery(servicesQuery)
  const [dialog, setDialog] = useState<{ service: Service | null } | null>(null)
  const [history, setHistory] = useState<HistoryTarget | null>(null)
  const toggle = useToggleActive('/admin/services', servicesQuery.queryKey)
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  return (
    <Card>
      <div className="flex justify-end px-5 py-3">
        <Button size="sm" onClick={() => setDialog({ service: null })}>
          <Plus /> Nouveau service
        </Button>
      </div>
      <Table>
        <thead>
          <tr>
            <Th>Code</Th>
            <Th>Nom</Th>
            <Th>Direction</Th>
            <Th className="text-right">Utilisateurs</Th>
            <Th className="text-right">Actions</Th>
          </tr>
        </thead>
        <tbody>
          {query.data.map((s) => (
            <tr key={s.id} className={s.active ? '' : 'text-ink-3'}>
              <Td className="ref">{s.code}</Td>
              <Td className="font-medium">
                <span className="flex items-center gap-2">
                  {s.name} <InactiveBadge active={s.active} />
                </span>
              </Td>
              <Td>{s.direction}</Td>
              <Td className="text-right tabular-nums">{s.users_count}</Td>
              <Td>
                <RowActions
                  name={`le service ${s.code}`}
                  active={s.active}
                  onEdit={() => setDialog({ service: s })}
                  onHistory={() => setHistory({ type: 'services', id: s.id, name: `service ${s.code}` })}
                  toggle={{ pending: toggle.isPending, run: (active) => toggle.mutate({ id: s.id, active, name: `Service ${s.code}` }) }}
                />
              </Td>
            </tr>
          ))}
        </tbody>
      </Table>
      {dialog && (dialog.service ? <ServiceEditDialog service={dialog.service} onClose={() => setDialog(null)} /> : <ServiceDialog onClose={() => setDialog(null)} />)}
      {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
    </Card>
  )
}

function ServiceDialog({ onClose }: { onClose: () => void }) {
  const form = useForm<ServiceForm>({ resolver: zodResolver(serviceSchema), defaultValues: { code: '', name: '', direction: '' } })
  const e = form.formState.errors
  return (
    <FormDialog title="Nouveau service" onClose={onClose} submit={(v) => api.post('/admin/services', v)} invalidate={[servicesQuery.queryKey]} form={form} success={(v) => `Service ${v.code} créé.`}>
      <TextField id="svc-code" label="Code" className="ref uppercase" placeholder="ex. JUR" error={e.code?.message} {...form.register('code')} />
      <TextField id="svc-name" label="Nom" error={e.name?.message} {...form.register('name')} />
      <TextField id="svc-direction" label="Direction" error={e.direction?.message} {...form.register('direction')} />
    </FormDialog>
  )
}

function ServiceEditDialog({ service, onClose }: { service: Service; onClose: () => void }) {
  const form = useForm<ServiceEditForm>({ resolver: zodResolver(serviceEditSchema), defaultValues: { name: service.name, direction: service.direction } })
  const e = form.formState.errors
  return (
    <FormDialog
      title={`Modifier le service ${service.code}`}
      onClose={onClose}
      submit={(v) => api.patch(`/admin/services/${service.id}`, v)}
      invalidate={[servicesQuery.queryKey]}
      form={form}
      success={() => `Service ${service.code} modifié.`}
      submitLabel="Enregistrer"
    >
      <p className="text-sm text-ink-3">Le code {service.code} ne peut pas être modifié : il figure dans les références existantes.</p>
      <TextField id="svc-name" label="Nom" error={e.name?.message} {...form.register('name')} />
      <TextField id="svc-direction" label="Direction" error={e.direction?.message} {...form.register('direction')} />
    </FormDialog>
  )
}

// ——— Plan de classement ———

function ClassificationTab() {
  const query = useQuery(classificationQuery)
  const [closed, setClosed] = useState<Set<string>>(new Set())
  const [adding, setAdding] = useState<{ parent: ClassificationNode | null } | null>(null)
  const [editing, setEditing] = useState<ClassificationNode | null>(null)
  const [history, setHistory] = useState<HistoryTarget | null>(null)
  const toggle = useToggleActive('/admin/classification', classificationQuery.queryKey)
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  const nodes = query.data
  const children = (pid: string | null) => nodes.filter((n) => n.parent_id === pid).sort((a, b) => a.code.localeCompare(b.code, 'fr', { numeric: true }))
  const version = nodes.length ? Math.max(...nodes.map((n) => n.version)) : 1
  const render = (n: ClassificationNode, depth: number): ReactNode => {
    const kids = children(n.id)
    const isOpen = !closed.has(n.id)
    return (
      <li key={n.id} role="treeitem" aria-expanded={kids.length ? isOpen : undefined} aria-selected={false}>
        <div className={`group flex items-center gap-2 border-b border-line py-2 pr-5 ${n.active ? '' : 'text-ink-3'}`} style={{ paddingLeft: `${1.25 + depth * 1.5}rem` }}>
          {kids.length ? (
            <button
              type="button"
              className="rounded p-0.5 text-ink-3 hover:bg-paper-hover"
              aria-label={isOpen ? `Replier ${n.label}` : `Déplier ${n.label}`}
              onClick={() => {
                const next = new Set(closed)
                if (isOpen) next.add(n.id)
                else next.delete(n.id)
                setClosed(next)
              }}
            >
              {isOpen ? <ChevronDown className="size-4" /> : <ChevronRight className="size-4" />}
            </button>
          ) : (
            <span className="w-5" />
          )}
          <span className="ref w-16 text-ink-3">{n.code}</span>
          <span className="flex flex-1 items-center gap-2">
            {n.label} <InactiveBadge active={n.active} />
          </span>
          {n.version > 1 && <Badge tone="primary">v{n.version}</Badge>}
          <span className="flex items-center opacity-0 group-focus-within:opacity-100 group-hover:opacity-100">
            {n.active && (
              <Button variant="ghost" size="sm" onClick={() => setAdding({ parent: n })}>
                <Plus /> Sous-rubrique
              </Button>
            )}
            <RowActions
              name={`la rubrique ${n.code}`}
              active={n.active}
              onEdit={() => setEditing(n)}
              onHistory={() => setHistory({ type: 'classification', id: n.id, name: `rubrique ${n.code}` })}
              toggle={{ pending: toggle.isPending, run: (active) => toggle.mutate({ id: n.id, active, name: `Rubrique ${n.code}` }) }}
            />
          </span>
        </div>
        {kids.length > 0 && isOpen && <ul role="group">{kids.map((k) => render(k, depth + 1))}</ul>}
      </li>
    )
  }
  return (
    <Card>
      <div className="flex items-center justify-between px-5 py-3">
        <span className="text-sm text-ink-3">
          Version {version} du plan de classement · {nodes.length} rubriques ({nodes.filter((n) => !n.active).length} désactivées)
        </span>
        <Button size="sm" onClick={() => setAdding({ parent: null })}>
          <Plus /> Nouvelle rubrique
        </Button>
      </div>
      <ul role="tree" aria-label="Plan de classement" className="border-t border-line">
        {children(null).map((n) => render(n, 0))}
      </ul>
      {adding && <ClassificationDialog nodes={nodes.filter((n) => n.active)} parent={adding.parent} onClose={() => setAdding(null)} />}
      {editing && <ClassificationEditDialog node={editing} onClose={() => setEditing(null)} />}
      {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
    </Card>
  )
}

function ClassificationDialog({ nodes, parent, onClose }: { nodes: ClassificationNode[]; parent: ClassificationNode | null; onClose: () => void }) {
  const form = useForm<ClassificationForm>({ resolver: zodResolver(classificationSchema), defaultValues: { parent_id: parent?.id ?? '', code: parent ? `${parent.code}.` : '', label: '' } })
  const e = form.formState.errors
  return (
    <FormDialog
      title="Nouvelle rubrique"
      onClose={onClose}
      submit={(v) => api.post('/admin/classification', { ...v, parent_id: v.parent_id || null })}
      invalidate={[classificationQuery.queryKey]}
      form={form}
      success={(v) => `Rubrique ${v.code} ajoutée.`}
    >
      <div>
        <Label htmlFor="cls-parent">Rubrique parente</Label>
        <Select id="cls-parent" className="mt-1 w-full" aria-invalid={!!e.parent_id} aria-describedby="cls-parent-err" {...form.register('parent_id')}>
          <option value="">— Racine —</option>
          {nodes.map((n) => (
            <option key={n.id} value={n.id}>
              {n.code} · {n.label}
            </option>
          ))}
        </Select>
        <FieldError id="cls-parent-err" message={e.parent_id?.message} />
      </div>
      <TextField id="cls-code" label="Code" className="ref" error={e.code?.message} {...form.register('code')} />
      <TextField id="cls-label" label="Libellé" error={e.label?.message} {...form.register('label')} />
    </FormDialog>
  )
}

function ClassificationEditDialog({ node, onClose }: { node: ClassificationNode; onClose: () => void }) {
  const form = useForm<ClassificationEditForm>({ resolver: zodResolver(classificationEditSchema), defaultValues: { label: node.label } })
  return (
    <FormDialog
      title={`Renommer la rubrique ${node.code}`}
      onClose={onClose}
      submit={(v) => api.patch(`/admin/classification/${node.id}`, v)}
      invalidate={[classificationQuery.queryKey]}
      form={form}
      success={() => `Rubrique ${node.code} renommée (version ${node.version + 1}).`}
      submitLabel="Enregistrer"
    >
      <p className="text-sm text-ink-3">Le code ne change pas. La rubrique passera en version {node.version + 1} ; l’ancien libellé reste dans son historique.</p>
      <TextField id="cls-label" label="Libellé" error={form.formState.errors.label?.message} {...form.register('label')} />
    </FormDialog>
  )
}

// ——— Types documentaires ———

const rulesQuery = { queryKey: ['retention', 'rules'], queryFn: ({ signal }: { signal: AbortSignal }) => api.get<{ data: RetentionRule[] }>('/retention/rules', undefined, signal).then((r) => r.data) }

function TypesTab() {
  const query = useQuery(documentTypesQuery)
  const [dialog, setDialog] = useState<{ type: DocumentType | null } | null>(null)
  const [history, setHistory] = useState<HistoryTarget | null>(null)
  const toggle = useToggleActive('/admin/document-types', documentTypesQuery.queryKey)
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  return (
    <Card>
      <div className="flex justify-end px-5 py-3">
        <Button size="sm" onClick={() => setDialog({ type: null })}>
          <Plus /> Nouveau type
        </Button>
      </div>
      <Table>
        <thead>
          <tr>
            <Th>Code</Th>
            <Th>Libellé</Th>
            <Th>Métadonnées obligatoires</Th>
            <Th>Règle de conservation</Th>
            <Th className="text-right">Actions</Th>
          </tr>
        </thead>
        <tbody>
          {query.data.map((t) => (
            <tr key={t.id} className={t.active ? '' : 'text-ink-3'}>
              <Td className="ref">{t.code}</Td>
              <Td className="font-medium">
                <span className="flex items-center gap-2">
                  {t.label} <InactiveBadge active={t.active} />
                </span>
              </Td>
              <Td>
                <span className="flex flex-wrap gap-1">
                  {t.required_fields.length ? t.required_fields.map((f) => <Badge key={f.key}>{f.label}</Badge>) : <span className="text-ink-3">—</span>}
                </span>
              </Td>
              <Td>{t.retention_rule}</Td>
              <Td>
                <RowActions
                  name={`le type ${t.code}`}
                  active={t.active}
                  onEdit={() => setDialog({ type: t })}
                  onHistory={() => setHistory({ type: 'document-types', id: t.id, name: `type ${t.code}` })}
                  toggle={{ pending: toggle.isPending, run: (active) => toggle.mutate({ id: t.id, active, name: `Type ${t.code}` }) }}
                />
              </Td>
            </tr>
          ))}
        </tbody>
      </Table>
      {dialog && <DocumentTypeDialog type={dialog.type} onClose={() => setDialog(null)} />}
      {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
    </Card>
  )
}

/** Création ou modification d'un type ; en modification le code est figé et les clés des champs existants sont conservées. */
function DocumentTypeDialog({ type, onClose }: { type: DocumentType | null; onClose: () => void }) {
  const rules = useQuery(rulesQuery)
  const form = useForm<DocumentTypeForm>({
    resolver: zodResolver(documentTypeSchema),
    defaultValues: type
      ? { code: type.code, label: type.label, retention_rule: type.retention_rule, required_fields: type.required_fields.map((f) => ({ label: f.label, type: f.type as 'text' | 'date' | 'number' })) }
      : { code: '', label: '', retention_rule: '', required_fields: [] },
  })
  const fields = useFieldArray({ control: form.control, name: 'required_fields' })
  const e = form.formState.errors
  const existingKey = (label: string) => type?.required_fields.find((f) => f.label === label.trim())?.key
  const payload = (v: DocumentTypeForm) => ({
    label: v.label,
    retention_rule: v.retention_rule,
    required_fields: v.required_fields.map((f) => ({ key: existingKey(f.label) ?? slug(f.label), label: f.label, type: f.type })),
  })
  return (
    <FormDialog
      title={type ? `Modifier le type ${type.code}` : 'Nouveau type documentaire'}
      onClose={onClose}
      submit={(v) => (type ? api.patch(`/admin/document-types/${type.id}`, payload(v)) : api.post('/admin/document-types', { code: v.code, ...payload(v) }))}
      invalidate={[documentTypesQuery.queryKey, rulesQuery.queryKey]}
      form={form}
      success={(v) => (type ? `Type ${type.code} modifié.` : `Type ${v.code} créé.`)}
      submitLabel={type ? 'Enregistrer' : 'Créer'}
    >
      <div className="grid gap-4 sm:grid-cols-[8rem_minmax(0,1fr)]">
        <TextField id="dt-code" label="Code" className="ref uppercase" placeholder="FAC" readOnly={!!type} error={e.code?.message} {...form.register('code')} />
        <TextField id="dt-label" label="Libellé" error={e.label?.message} {...form.register('label')} />
      </div>
      <div>
        <Label htmlFor="dt-rule">Règle de conservation</Label>
        <Select id="dt-rule" className="mt-1 w-full" aria-invalid={!!e.retention_rule} aria-describedby="dt-rule-err" {...form.register('retention_rule')}>
          <option value="">Choisir…</option>
          {rules.data?.map((r) => (
            <option key={r.id} value={r.category}>
              {r.category} ({r.duration_months / 12} ans)
            </option>
          ))}
        </Select>
        <FieldError id="dt-rule-err" message={e.retention_rule?.message} />
      </div>
      <fieldset>
        <legend className="text-sm font-medium text-ink-2">Métadonnées spécifiques obligatoires</legend>
        {type && <p className="mt-1 text-xs text-ink-3">Les changements s’appliquent aux prochains dépôts ; les documents existants gardent leurs métadonnées.</p>}
        <ul className="mt-2 space-y-2">
          {fields.fields.map((f, i) => (
            <li key={f.id}>
              <div className="flex gap-2">
                <Input aria-label={`Libellé du champ ${i + 1}`} className="h-11 text-sm" placeholder="ex. Numéro de facture" aria-invalid={!!e.required_fields?.[i]?.label} aria-describedby={`dt-f${i}-err`} {...form.register(`required_fields.${i}.label`)} />
                <Select aria-label={`Type du champ ${i + 1}`} className="h-11" {...form.register(`required_fields.${i}.type`)}>
                  <option value="text">Texte</option>
                  <option value="date">Date</option>
                  <option value="number">Nombre</option>
                </Select>
                <Button variant="ghost" size="icon" aria-label={`Retirer le champ ${i + 1}`} onClick={() => fields.remove(i)}>
                  <Trash2 />
                </Button>
              </div>
              <FieldError id={`dt-f${i}-err`} message={e.required_fields?.[i]?.label?.message} />
            </li>
          ))}
        </ul>
        <FieldError id="dt-fields-err" message={e.required_fields?.root?.message ?? e.required_fields?.message} />
        <Button variant="link" size="sm" className="mt-2" onClick={() => fields.append({ label: '', type: 'text' })}>
          <Plus /> Ajouter un champ
        </Button>
      </fieldset>
    </FormDialog>
  )
}

// ——— Confidentialité ———

function ConfidentialityTab() {
  const query = useQuery(confidentialityQuery)
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  return (
    <Card>
      <Table>
        <thead>
          <tr>
            <Th>Rang</Th>
            <Th>Niveau</Th>
            <Th>Description</Th>
          </tr>
        </thead>
        <tbody>
          {query.data
            .slice()
            .sort((a, b) => a.rank - b.rank)
            .map((c) => (
              <tr key={c.code}>
                <Td className="tabular-nums">{c.rank}</Td>
                <Td>
                  <ConfidentialityBadge level={c.code} always />
                </Td>
                <Td>{c.description}</Td>
              </tr>
            ))}
        </tbody>
      </Table>
      <p className="px-5 py-3 text-xs text-ink-3">Les niveaux sont fixés par la politique de sécurité DCS ; leur modification passe par le RSSI.</p>
    </Card>
  )
}

// ——— Règles de conservation ———

function RulesTab() {
  const query = useQuery(rulesQuery)
  const [dialog, setDialog] = useState<{ rule: RetentionRule | null } | null>(null)
  const [history, setHistory] = useState<HistoryTarget | null>(null)
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  return (
    <Card>
      <div className="flex justify-end px-5 py-3">
        <Button size="sm" onClick={() => setDialog({ rule: null })}>
          <Plus /> Nouvelle règle
        </Button>
      </div>
      <Table>
        <thead>
          <tr>
            <Th>Catégorie</Th>
            <Th>Durée</Th>
            <Th>Point de départ</Th>
            <Th>Sort final</Th>
            <Th>Approbation</Th>
            <Th className="text-right">Types</Th>
            <Th className="text-right">Actions</Th>
          </tr>
        </thead>
        <tbody>
          {query.data.map((r) => (
            <tr key={r.id}>
              <Td className="font-medium">{r.category}</Td>
              <Td className="tabular-nums">{r.duration_months / 12} ans</Td>
              <Td>{r.trigger_event}</Td>
              <Td>{DISPOSITIONS[r.final_disposition]}</Td>
              <Td className="whitespace-nowrap">
                {r.approved_by} · {formatDate(r.approved_at)}
              </Td>
              <Td className="text-right tabular-nums">{r.document_types_count}</Td>
              <Td>
                <RowActions name={`la règle ${r.category}`} onEdit={() => setDialog({ rule: r })} onHistory={() => setHistory({ type: 'retention-rules', id: r.id, name: r.category })} />
              </Td>
            </tr>
          ))}
        </tbody>
      </Table>
      <p className="px-5 py-3 text-xs text-ink-3">
        Les règles sont saisies d’après la décision écrite de l’autorité de DCS. Une modification exige une nouvelle approbation et un motif ; elle recalcule les échéances, mais ne change pas les
        propositions d’élimination déjà ouvertes.
      </p>
      {dialog && <RuleDialog rule={dialog.rule} onClose={() => setDialog(null)} />}
      {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
    </Card>
  )
}

function RuleDialog({ rule, onClose }: { rule: RetentionRule | null; onClose: () => void }) {
  const form = useForm<RetentionRuleForm>({
    resolver: zodResolver(retentionRuleSchema(!!rule)),
    defaultValues: rule
      ? { category: rule.category, duration_years: String(rule.duration_months / 12), trigger_event: rule.trigger_event, final_disposition: rule.final_disposition, approved_by: rule.approved_by, approved_at: '', reason: '' }
      : { category: '', duration_years: '', trigger_event: '', final_disposition: 'elimination', approved_by: '', approved_at: '', reason: '' },
  })
  const e = form.formState.errors
  const payload = (v: RetentionRuleForm) => ({ ...v, duration_years: Number(v.duration_years), reason: rule ? v.reason : undefined })
  return (
    <FormDialog
      title={rule ? `Modifier la règle « ${rule.category} »` : 'Nouvelle règle de conservation'}
      onClose={onClose}
      submit={(v) => (rule ? api.patch(`/admin/retention-rules/${rule.id}`, payload(v)) : api.post('/admin/retention-rules', payload(v)))}
      invalidate={[rulesQuery.queryKey, documentTypesQuery.queryKey, ['retention']]}
      form={form}
      success={(v) => (rule ? `Règle « ${v.category} » modifiée.` : `Règle « ${v.category} » créée.`)}
      submitLabel={rule ? 'Enregistrer' : 'Créer'}
    >
      <TextField id="rr-category" label="Catégorie" placeholder="ex. Marchés publics" error={e.category?.message} {...form.register('category')} />
      <div className="grid gap-4 sm:grid-cols-[8rem_minmax(0,1fr)]">
        <TextField id="rr-duration" label="Durée (années)" type="number" error={e.duration_years?.message} {...form.register('duration_years')} />
        <TextField id="rr-trigger" label="Point de départ" placeholder="ex. Fin du marché" error={e.trigger_event?.message} {...form.register('trigger_event')} />
      </div>
      <div>
        <Label htmlFor="rr-disposition">Sort final</Label>
        <Select id="rr-disposition" className="mt-1 w-full" aria-invalid={!!e.final_disposition} aria-describedby="rr-disposition-err" {...form.register('final_disposition')}>
          {Object.entries(DISPOSITIONS).map(([value, label]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </Select>
        <FieldError id="rr-disposition-err" message={e.final_disposition?.message} />
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField id="rr-approved-by" label="Approuvée par" placeholder="ex. Direction générale" error={e.approved_by?.message} {...form.register('approved_by')} />
        <TextField id="rr-approved-at" label={rule ? 'Date de la nouvelle approbation' : 'Date d’approbation'} type="date" error={e.approved_at?.message} {...form.register('approved_at')} />
      </div>
      {rule && (
        <div>
          <Label htmlFor="rr-reason">Motif de la modification</Label>
          <Textarea id="rr-reason" className="mt-1" placeholder="ex. Note de service DG du 05/12/2026" aria-invalid={!!e.reason} aria-describedby="rr-reason-err" {...form.register('reason')} />
          <FieldError id="rr-reason-err" message={e.reason?.message} />
          {rule.document_types_count > 0 && (
            <p className="mt-2 text-xs text-ink-3">
              Cette règle s’applique à {rule.document_types_count} type(s) documentaire(s) : leurs échéances seront recalculées.
            </p>
          )}
        </div>
      )}
    </FormDialog>
  )
}
