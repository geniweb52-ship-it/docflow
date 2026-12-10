import { zodResolver } from '@hookform/resolvers/zod'
import { keepPreviousData, useMutation, useQuery, useQueryClient, type UseQueryResult } from '@tanstack/react-query'
import { KeyRound, Mail, Pause, Pencil, Play, Search, ShieldCheck, UserPlus } from 'lucide-react'
import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { Link } from 'react-router'
import { z } from 'zod'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { DataTable, type DataColumn } from '@/components/DataTable'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge, UserStatusBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { useMe } from '@/features/auth/api'
import { servicesQuery } from '@/features/common/referentials'
import { usePageSize } from '@/lib/usePageSize'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { AdminUser, ListResponse, Permission, Role } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'
import { AdminNav } from './AdminNav'

const rolesQuery = { queryKey: ['admin', 'roles'], queryFn: ({ signal }: { signal: AbortSignal }) => api.get<{ data: Role[] }>('/admin/roles', undefined, signal).then((r) => r.data), staleTime: 5 * 60_000 }

type Action = 'suspend' | 'reactivate' | 'reset-mfa'
const ACTION_LABELS: Record<Action, { title: string; confirm: string; description: string; danger: boolean }> = {
  suspend: { title: 'Suspendre le compte', confirm: 'Suspendre', description: 'Toutes les sessions ouvertes seront révoquées immédiatement.', danger: true },
  reactivate: { title: 'Réactiver le compte', confirm: 'Réactiver', description: 'L’utilisateur pourra de nouveau se connecter.', danger: false },
  'reset-mfa': { title: 'Réinitialiser le MFA', confirm: 'Réinitialiser', description: 'L’utilisateur devra enrôler un nouvel appareil à sa prochaine connexion.', danger: true },
}

/** Utilisateurs, rôles et périmètres (CDC §4.14). Tout changement de droits exige un motif tracé. */
export default function UsersPage() {
  const qc = useQueryClient()
  const { data: me } = useMe()
  const { values, page, set } = useUrlState(['q', 'status', 'role', 'inactive', 'sort'] as const, { sort: 'name' })
  const [draft, setDraft] = useState(values.q)
  const [editing, setEditing] = useState<AdminUser | 'new' | null>(null)
  const [action, setAction] = useState<{ user: AdminUser; kind: Action } | null>(null)
  const roles = useQuery(rolesQuery)
  const perPage = usePageSize(25)
  const query = useQuery({
    queryKey: ['admin', 'users', values, page, perPage],
    queryFn: ({ signal }) => api.get<ListResponse<AdminUser>>('/admin/users', { ...values, page, per_page: perPage }, signal),
    placeholderData: keepPreviousData,
  })
  const act = useMutation({
    mutationFn: ({ user, kind, reason }: { user: AdminUser; kind: Action; reason: string }) => api.post<{ data: AdminUser }>(`/admin/users/${user.id}/${kind}`, { reason }),
    onSuccess: (r, v) => {
      void qc.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast(`${ACTION_LABELS[v.kind].title} : ${r.data.name}.`)
      setAction(null)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const resend = useMutation({
    mutationFn: (user: AdminUser) => api.post<{ data: AdminUser }>(`/admin/users/${user.id}/invitation`),
    onSuccess: (r) => toast(`Invitation renvoyée à ${r.data.email} ; l’ancien lien ne fonctionne plus.`),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const roleLabel = (code: string) => roles.data?.find((r) => r.code === code)?.label ?? code

  const columns: DataColumn<AdminUser>[] = [
    {
      id: 'name',
      accessorKey: 'name',
      header: 'Nom',
      enableHiding: false,
      cell: ({ row }) => (
        <span className="block min-w-44">
          <span className="font-medium">{row.original.name}</span>
          <span className="block text-xs text-ink-3">
            {row.original.username} · {row.original.email}
          </span>
        </span>
      ),
    },
    { id: 'service', accessorFn: (u) => u.service.name, header: 'Service' },
    {
      id: 'roles',
      accessorKey: 'roles',
      header: 'Rôles',
      enableSorting: false,
      cell: ({ row }) => (
        <span className="flex flex-wrap gap-1">
          {row.original.roles.map((r) => (
            <Badge key={r} tone="primary">
              {roleLabel(r)}
            </Badge>
          ))}
        </span>
      ),
    },
    { id: 'confidentiality', accessorKey: 'max_confidentiality', header: 'Habilitation', enableSorting: false, cell: ({ row }) => <ConfidentialityBadge level={row.original.max_confidentiality} /> },
    {
      id: 'mfa',
      header: 'MFA',
      enableSorting: false,
      cell: ({ row }) =>
        row.original.mfa_enabled ? (
          <Badge tone="success">Activé</Badge>
        ) : row.original.mfa_required ? (
          <Badge tone="warning">Requis, non activé</Badge>
        ) : (
          <span className="text-sm text-ink-3">Non requis</span>
        ),
    },
    { id: 'status', accessorKey: 'status', header: 'Statut', enableSorting: false, cell: ({ row }) => <UserStatusBadge status={row.original.status} /> },
    {
      id: 'last_login_at',
      accessorKey: 'last_login_at',
      header: 'Dernière connexion',
      cell: ({ row }) => (
        <span className="flex flex-wrap items-center gap-2 whitespace-nowrap tabular-nums">
          {row.original.last_login_at ? formatDateTime(row.original.last_login_at) : '—'}
          {row.original.inactive && <Badge tone="warning">Inactif</Badge>}
        </span>
      ),
    },
    {
      id: 'actions',
      header: '',
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => {
        const u = row.original
        const self = u.id === me?.id
        return (
          <span className="flex justify-end gap-1">
            <Button variant="ghost" size="icon" onClick={() => setEditing(u)} aria-label={`Modifier ${u.name}`} title="Modifier">
              <Pencil />
            </Button>
            {u.status === 'suspendu' ? (
              <Button variant="ghost" size="icon" disabled={self} onClick={() => setAction({ user: u, kind: 'reactivate' })} aria-label={`Réactiver ${u.name}`} title="Réactiver">
                <Play />
              </Button>
            ) : (
              <Button variant="ghost" size="icon" disabled={self} onClick={() => setAction({ user: u, kind: 'suspend' })} aria-label={`Suspendre ${u.name}`} title={self ? 'Impossible sur votre propre compte' : 'Suspendre'}>
                <Pause />
              </Button>
            )}
            {u.status === 'invite' && (
              <Button variant="ghost" size="icon" disabled={resend.isPending} onClick={() => resend.mutate(u)} aria-label={`Renvoyer l’invitation à ${u.name}`} title="Renvoyer l’invitation">
                <Mail />
              </Button>
            )}
            <Button variant="ghost" size="icon" disabled={self || !u.mfa_enabled} onClick={() => setAction({ user: u, kind: 'reset-mfa' })} aria-label={`Réinitialiser le MFA de ${u.name}`} title="Réinitialiser le MFA">
              <KeyRound />
            </Button>
          </span>
        )
      },
    },
  ]

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Administration"
        subtitle="Comptes, rôles et périmètres. Chaque modification de droits est tracée avec son motif."
        actions={
          <Button onClick={() => setEditing('new')}>
            <UserPlus /> Nouvel utilisateur
          </Button>
        }
      />
      <AdminNav />
      <Card className="pt-4">
        <DataTable
          id="admin-users"
          caption="Utilisateurs"
          columns={columns}
          data={query.data?.data}
          isPending={query.isPending}
          error={query.error}
          onRetry={() => void query.refetch()}
          dimmed={query.isPlaceholderData}
          sort={values.sort}
          onSortChange={(sort) => set({ sort })}
          emptyMessage="Aucun utilisateur ne correspond à ces filtres."
          toolbar={
            <>
              <form
                role="search"
                className="relative w-full sm:w-64"
                onSubmit={(e) => {
                  e.preventDefault()
                  set({ q: draft.trim() })
                }}
              >
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                <Input value={draft} onChange={(e) => setDraft(e.target.value)} onBlur={() => draft !== values.q && set({ q: draft.trim() })} placeholder="Nom, identifiant, courriel…" aria-label="Filtrer les utilisateurs" className="h-11 pl-9 text-sm" />
              </form>
              <Select aria-label="Rôle" value={values.role} onChange={(e) => set({ role: e.target.value })} className="h-11">
                <option value="">Tous les rôles</option>
                {roles.data?.map((r) => (
                  <option key={r.code} value={r.code}>
                    {r.label}
                  </option>
                ))}
              </Select>
              <Select aria-label="Statut" value={values.status} onChange={(e) => set({ status: e.target.value })} className="h-11">
                <option value="">Tous les statuts</option>
                <option value="actif">Actif</option>
                <option value="invite">Invité</option>
                <option value="suspendu">Suspendu</option>
              </Select>
              <Select aria-label="Activité" value={values.inactive} onChange={(e) => set({ inactive: e.target.value })} className="h-11">
                <option value="">Toute activité</option>
                <option value="1">Comptes inactifs</option>
              </Select>
            </>
          }
        />
        {query.data && <Pagination page={query.data.meta.page} last={query.data.meta.last_page} total={query.data.meta.total} onPage={(p) => set({ page: p })} />}
      </Card>

      <RolesMatrix roles={roles} />

      {editing && <UserDialog user={editing === 'new' ? null : editing} roles={roles.data ?? []} onClose={() => setEditing(null)} />}
      {action && (
        <ConfirmDialog
          open
          onOpenChange={(o) => !o && setAction(null)}
          title={`${ACTION_LABELS[action.kind].title} — ${action.user.name}`}
          description={ACTION_LABELS[action.kind].description}
          confirmLabel={ACTION_LABELS[action.kind].confirm}
          danger={ACTION_LABELS[action.kind].danger}
          requireReason
          pending={act.isPending}
          onConfirm={(reason) => act.mutate({ user: action.user, kind: action.kind, reason })}
        />
      )}
    </div>
  )
}

const PERMISSION_GROUPS: { label: string; permissions: Permission[] }[] = [
  { label: 'Consultation', permissions: ['dashboard.view', 'search.use', 'box.view', 'location.view', 'document.view', 'inventory.view', 'retention.view'] },
  { label: 'Archives physiques', permissions: ['box.create', 'box.update', 'location.manage', 'label.print', 'movement.create', 'inventory.manage'] },
  { label: 'Prêts', permissions: ['loan.request', 'loan.approve'] },
  { label: 'Documents', permissions: ['document.create', 'document.download'] },
  { label: 'Gouvernance', permissions: ['disposal.approve', 'audit.view', 'export.run', 'admin.access'] },
]

function RolesMatrix({ roles }: { roles: UseQueryResult<Role[]> }) {
  return (
    <Card className="mt-6" aria-labelledby="roles-title">
      <CardHeader titleId="roles-title" title="Matrice des rôles" action={<span className="text-xs text-ink-3">lecture seule — les rôles sont définis par le backend</span>} />
      {roles.isPending ? (
        <Loading />
      ) : roles.isError ? (
        <ErrorState error={roles.error} onRetry={() => void roles.refetch()} />
      ) : (
        <Table>
          <thead>
            <tr>
              <Th>Permission</Th>
              {roles.data.map((r) => (
                <Th key={r.code} className="text-center">
                  {r.label}
                  {r.mfa_required && <ShieldCheck className="ml-1 inline size-3.5 text-brand" aria-label="MFA obligatoire" />}
                </Th>
              ))}
            </tr>
          </thead>
          <tbody>
            {PERMISSION_GROUPS.map((g) => [
              <tr key={g.label}>
                <Td colSpan={roles.data.length + 1} className="eyebrow bg-paper">
                  {g.label}
                </Td>
              </tr>,
              ...g.permissions.map((p) => (
                <tr key={p}>
                  <Td className="ref text-xs">{p}</Td>
                  {roles.data.map((r) => (
                    <Td key={r.code} className="text-center">
                      {r.permissions.includes(p) ? <span className="text-success" aria-label="Oui">●</span> : <span className="text-line-strong" aria-label="Non">·</span>}
                    </Td>
                  ))}
                </tr>
              )),
            ])}
          </tbody>
        </Table>
      )}
    </Card>
  )
}

const userSchema = z.object({
  name: z.string().trim().min(3, 'Nom complet obligatoire.'),
  username: z
    .string()
    .trim()
    .toLowerCase()
    .regex(/^[a-z]\.[a-z-]{2,}$/, 'Format attendu : initiale.nom (ex. a.ndiaye).'),
  email: z.string().trim().email('Adresse courriel invalide.'),
  service_id: z.string().min(1, 'Service obligatoire.'),
  roles: z.array(z.string()).min(1, 'Au moins un rôle.'),
  max_confidentiality: z.enum(['public', 'interne', 'confidentiel', 'secret']),
  reason: z.string().optional(),
})
type UserForm = z.infer<typeof userSchema>

function UserDialog({ user, roles, onClose }: { user: AdminUser | null; roles: Role[]; onClose: () => void }) {
  const qc = useQueryClient()
  const services = useQuery(servicesQuery)
  const { register, handleSubmit, control, setError, formState } = useForm<UserForm>({
    resolver: zodResolver(userSchema),
    defaultValues: user
      ? { name: user.name, username: user.username, email: user.email, service_id: user.service.id, roles: user.roles, max_confidentiality: user.max_confidentiality, reason: '' }
      : { name: '', username: '', email: '', service_id: '', roles: [], max_confidentiality: 'interne', reason: '' },
  })
  const e = formState.errors
  const v = useWatch({ control }) as UserForm
  const rightsChanged = !!user && (v.roles.slice().sort().join() !== user.roles.slice().sort().join() || v.max_confidentiality !== user.max_confidentiality || v.service_id !== user.service.id)
  const mfaRequired = v.roles.some((r) => roles.find((x) => x.code === r)?.mfa_required)
  const save = useMutation({
    mutationFn: (input: UserForm) => (user ? api.patch<{ data: AdminUser }>(`/admin/users/${user.id}`, input) : api.post<{ data: AdminUser; meta?: { invitation_sent: boolean } }>('/admin/users', input)),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['admin', 'users'] })
      if (user) toast(`Compte de ${r.data.name} mis à jour.`)
      else if ((r as { meta?: { invitation_sent?: boolean } }).meta?.invitation_sent === false) toast(`Compte créé, mais le courriel d’invitation n’a pas pu partir. Vérifiez la messagerie puis utilisez « Renvoyer l’invitation ».`, 'error')
      else toast(`Invitation envoyée à ${r.data.email}.`)
      onClose()
    },
    onError: (err) => {
      if (isApiError(err)) for (const [k, msgs] of Object.entries(err.fieldErrors)) setError(k as keyof UserForm, { message: msgs[0] })
    },
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={user ? `Modifier ${user.name}` : 'Nouvel utilisateur'} description={user ? undefined : 'Un courriel d’invitation est envoyé ; le compte reste « invité » jusqu’à ce que l’utilisateur choisisse son mot de passe.'} className="max-w-2xl">
        <form
          noValidate
          className="space-y-4"
          onSubmit={handleSubmit((input) => {
            if (rightsChanged && (!input.reason || input.reason.trim().length < 5)) return setError('reason', { message: 'Un motif est obligatoire pour tout changement de droits.' })
            save.mutate(input)
          })}
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="u-name">Nom complet</Label>
              <Input id="u-name" className="mt-1 h-11" aria-invalid={!!e.name} aria-describedby="u-name-err" {...register('name')} />
              <FieldError id="u-name-err" message={e.name?.message} />
            </div>
            <div>
              <Label htmlFor="u-username">Identifiant</Label>
              <Input id="u-username" className="ref mt-1 h-11" placeholder="a.ndiaye" disabled={!!user} aria-invalid={!!e.username} aria-describedby="u-username-err" {...register('username')} />
              <FieldError id="u-username-err" message={e.username?.message} />
            </div>
            <div>
              <Label htmlFor="u-email">Courriel</Label>
              <Input id="u-email" type="email" className="mt-1 h-11" aria-invalid={!!e.email} aria-describedby="u-email-err" {...register('email')} />
              <FieldError id="u-email-err" message={e.email?.message} />
            </div>
            <div>
              <Label htmlFor="u-service">Service</Label>
              <Select id="u-service" className="mt-1 w-full" aria-invalid={!!e.service_id} aria-describedby="u-service-err" {...register('service_id')}>
                <option value="">Choisir…</option>
                {services.data?.filter((s) => s.active || s.id === user?.service.id).map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </Select>
              <FieldError id="u-service-err" message={e.service_id?.message} />
            </div>
          </div>
          <fieldset>
            <legend className="text-sm font-medium text-ink-2">Rôles</legend>
            <div className="mt-2 grid gap-2 sm:grid-cols-2">
              {roles.map((r) => (
                <label key={r.code} className="flex items-start gap-2 rounded-md border border-line px-3 py-2 text-sm has-checked:border-brand has-checked:bg-brand-soft">
                  <input type="checkbox" value={r.code} className="mt-0.5 size-4 accent-brand" {...register('roles')} />
                  <span>
                    <span className="font-medium">{r.label}</span>
                    <span className="block text-xs text-ink-3">
                      {r.permissions.length} permission(s){r.mfa_required && ' · MFA obligatoire'}
                    </span>
                  </span>
                </label>
              ))}
            </div>
            <FieldError id="u-roles-err" message={e.roles?.message} />
          </fieldset>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="u-conf">Habilitation maximale</Label>
              <Select id="u-conf" className="mt-1 w-full" {...register('max_confidentiality')}>
                <option value="public">Public</option>
                <option value="interne">Interne</option>
                <option value="confidentiel">Confidentiel</option>
                <option value="secret">Secret</option>
              </Select>
            </div>
            {mfaRequired && (
              <p className="self-end rounded-md bg-brand-soft px-3 py-2 text-sm text-brand">
                <ShieldCheck className="mr-1 inline size-4" />
                Un de ces rôles impose le MFA à la connexion.
              </p>
            )}
          </div>
          {rightsChanged && (
            <div>
              <Label htmlFor="u-reason">Motif du changement de droits</Label>
              <textarea id="u-reason" rows={2} className="mt-1 w-full rounded-md border border-line-strong p-2 text-sm field-focus aria-[invalid=true]:border-danger" aria-invalid={!!e.reason} aria-describedby="u-reason-err" {...register('reason')} />
              <FieldError id="u-reason-err" message={e.reason?.message} />
            </div>
          )}
          {save.isError && isApiError(save.error) && !Object.keys(save.error.fieldErrors).length && <p className="text-sm text-danger">{errorMessage(save.error)}</p>}
          <div className="flex items-center justify-between gap-2">
            {user ? (
              <Link to={`/audit?object_reference=${encodeURIComponent(user.username)}`} className="text-sm text-brand hover:underline">
                Historique du compte
              </Link>
            ) : (
              <span />
            )}
            <div className="flex gap-2">
              <Button variant="outline" onClick={onClose}>
                Annuler
              </Button>
              <Button type="submit" disabled={save.isPending}>
                {user ? 'Enregistrer' : 'Créer et inviter'}
              </Button>
            </div>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
