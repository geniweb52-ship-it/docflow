import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Laptop, LogOut, ShieldCheck, ShieldOff } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { PageHeader } from '@/components/PageHeader'
import { ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { FieldError, Input, Label } from '@/components/ui/input'
import { meQuery, mustEnrolMfa, useMe } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { ConfidentialityCode, MfaSetup, SessionInfo } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { applyApiErrors, zx } from '@/lib/forms'
import { initials } from '@/lib/utils'

/** Profil : identité, habilitations, MFA, sessions actives et mot de passe (CDC §6). */
export default function ProfilePage() {
  const { data: me, isPending, error, refetch } = useMe()
  if (isPending) return <Loading />
  if (!me) return <ErrorState error={error} onRetry={() => void refetch()} />
  return (
    <div className="mx-auto max-w-5xl">
      <PageHeader title="Mon profil" />
      {mustEnrolMfa(me) && (
        <p role="alert" className="mb-6 flex items-center gap-2 rounded-md border border-warning/40 bg-warning-soft px-4 py-3 text-sm text-ink">
          <ShieldOff className="size-5 shrink-0 text-warning" aria-hidden />
          Votre rôle impose la double authentification. Activez-la ci-dessous pour accéder à DocFlow.
        </p>
      )}
      <div className="grid gap-6 lg:grid-cols-2">
        <Card aria-labelledby="id-title" className="lg:col-span-2">
          <CardHeader titleId="id-title" title="Identité et habilitations" />
          <div className="flex flex-wrap gap-6 px-5 pb-5">
            <span className="flex size-16 items-center justify-center rounded-full bg-paper-hover text-xl font-semibold text-ink-2" aria-hidden>
              {initials(me.name)}
            </span>
            <dl className="grid min-w-0 flex-1 basis-64 grid-cols-1 gap-x-4 gap-y-1 text-sm sm:grid-cols-[9rem_minmax(0,1fr)] sm:gap-y-2 max-sm:[&_dd]:mb-2 max-sm:[&_dd]:break-words">
              <dt className="text-ink-3">Nom</dt>
              <dd className="font-medium">{me.name}</dd>
              <dt className="text-ink-3">Identifiant</dt>
              <dd className="ref">{me.username}</dd>
              <dt className="text-ink-3">Courriel</dt>
              <dd>{me.email}</dd>
              <dt className="text-ink-3">Fonction</dt>
              <dd>
                {me.title} · {me.service.name}
              </dd>
              <dt className="text-ink-3">Rôles</dt>
              <dd className="flex flex-wrap gap-1">
                {me.roles.map((r) => (
                  <Badge key={r} tone="primary">
                    {r}
                  </Badge>
                ))}
              </dd>
              <dt className="text-ink-3">Périmètre</dt>
              <dd>
                <ul className="space-y-1">
                  {me.scopes.map((s) => (
                    <li key={s.service_id} className="flex items-center gap-2">
                      {s.service_name} <ConfidentialityBadge level={s.max_confidentiality as ConfidentialityCode} always />
                    </li>
                  ))}
                </ul>
              </dd>
            </dl>
          </div>
          <p className="border-t border-line px-5 py-3 text-xs text-ink-3">Pour modifier vos rôles ou votre périmètre, adressez une demande à l’administrateur fonctionnel.</p>
        </Card>
        <MfaCard enabled={me.mfa_enabled} required={me.mfa_required} />
        <NotificationsCard enabled={me.email_notifications} available={me.email_notifications_available} email={me.email} />
        <PasswordCard />
        <SessionsCard />
      </div>
    </div>
  )
}

const mfaSchema = z.object({ code: zx.totp() })
type MfaForm = z.infer<typeof mfaSchema>

function MfaCard({ enabled, required }: { enabled: boolean; required: boolean }) {
  const qc = useQueryClient()
  const { register, handleSubmit, setError, reset, formState } = useForm<MfaForm>({ resolver: zodResolver(mfaSchema), defaultValues: { code: '' } })
  const codeError = formState.errors.code?.message
  const setup = useMutation({ mutationFn: () => api.post<{ data: MfaSetup }>('/me/mfa/setup').then((r) => r.data), onError: (e) => toast(errorMessage(e), 'error') })
  const confirm = useMutation({
    mutationFn: (v: MfaForm) => api.post<void>('/me/mfa/confirm', v),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: meQuery.queryKey })
      setup.reset()
      reset()
      toast('Double authentification activée.')
    },
    onError: (e) => {
      if (!applyApiErrors(e, setError)) toast(errorMessage(e), 'error')
    },
  })
  return (
    <Card aria-labelledby="mfa-title">
      <CardHeader titleId="mfa-title" title="Double authentification" action={enabled ? <Badge tone="success">Activée</Badge> : <Badge tone="warning">{required ? 'Obligatoire — désactivée' : 'Désactivée'}</Badge>} />
      <div className="space-y-4 px-5 pb-5 text-sm">
        {enabled ? (
          <p className="flex gap-2 text-ink-2">
            <ShieldCheck className="size-5 shrink-0 text-success" />
            Un code à usage unique est demandé à chaque connexion. En cas de perte de l’appareil, demandez une réinitialisation à l’administrateur.
          </p>
        ) : !setup.data ? (
          <>
            <p className="flex gap-2 text-ink-2">
              <ShieldOff className="size-5 shrink-0 text-warning" />
              Protégez votre compte avec une application d’authentification (TOTP).
            </p>
            <Button onClick={() => setup.mutate()} disabled={setup.isPending}>
              Activer la double authentification
            </Button>
          </>
        ) : (
          <form noValidate className="space-y-3" onSubmit={handleSubmit((v) => confirm.mutate(v))}>
            <ol className="list-decimal space-y-1 pl-5 text-ink-2">
              <li>Ouvrez votre application d’authentification (Google Authenticator, Microsoft Authenticator…) et ajoutez un compte.</li>
              <li>
                Scannez ce QR code avec le téléphone :
                <img src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(setup.data.qr_svg)}`} alt="QR code de configuration de la double authentification" className="mt-2 size-44 rounded-md border border-line bg-white p-1" />
                <span className="mt-1 block text-ink-3">
                  Ou saisissez la clé à la main : <span className="ref font-semibold break-all text-ink select-all">{setup.data.secret.replace(/(.{4})/g, '$1 ').trim()}</span>
                  <br />
                  Elle ne contient que des lettres et les chiffres 2 à 7 : un « O » est toujours la lettre O, jamais un zéro.
                </span>
              </li>
              <li>Entrez le code à 6 chiffres affiché par l’application, avant qu’il ne change.</li>
            </ol>
            <div>
              <Label htmlFor="mfa-code">Code de vérification</Label>
              <Input id="mfa-code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="ref mt-1 h-11 w-40 tracking-widest" {...register('code')} aria-invalid={!!codeError} aria-describedby="mfa-code-err" />
              <FieldError id="mfa-code-err" message={codeError} />
            </div>
            <div className="flex gap-2">
              <Button type="submit" disabled={confirm.isPending}>
                Confirmer
              </Button>
              <Button variant="outline" onClick={() => setup.reset()}>
                Annuler
              </Button>
            </div>
          </form>
        )}
      </div>
    </Card>
  )
}

const passwordSchema = z
  .object({
    current: z.string().min(1, 'Mot de passe actuel obligatoire.'),
    password: z.string().min(12, '12 caractères minimum.'),
    confirmation: z.string(),
  })
  .refine((v) => v.password === v.confirmation, { path: ['confirmation'], message: 'Les deux saisies ne correspondent pas.' })
  .refine((v) => v.password !== v.current, { path: ['password'], message: 'Le nouveau mot de passe doit être différent de l’actuel.' })
type PasswordForm = z.infer<typeof passwordSchema>

/** Notifications par courriel (CDC technique §5.1) : la cloche reste toujours active. */
function NotificationsCard({ enabled, available, email }: { enabled: boolean; available: boolean; email: string }) {
  const qc = useQueryClient()
  const m = useMutation({
    mutationFn: (value: boolean) => api.patch('/me/preferences', { email_notifications: value }),
    onSuccess: (_r, value) => {
      void qc.invalidateQueries({ queryKey: meQuery.queryKey })
      toast(value ? 'Notifications par courriel activées.' : 'Notifications par courriel coupées.')
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  return (
    <Card aria-labelledby="notif-title">
      <CardHeader titleId="notif-title" title="Notifications" />
      <div className="space-y-3 px-5 pb-5 text-sm">
        <p className="text-ink-2">Les alertes (prêts en retard, éliminations, partages, commentaires…) arrivent toujours dans la cloche en haut de l’écran.</p>
        <label className="flex items-start gap-3">
          <input type="checkbox" className="mt-1" checked={enabled} disabled={m.isPending} onChange={(e) => m.mutate(e.target.checked)} />
          <span>
            Les recevoir aussi par courriel à <strong>{email}</strong>
            <span className="block text-xs text-ink-3">Le courriel ne contient que la référence et un lien : jamais l’intitulé ni le contenu d’un document.</span>
          </span>
        </label>
        {!available && <p className="text-xs text-warning">L’envoi par courriel n’est pas activé sur ce serveur pour l’instant : votre choix sera appliqué dès son activation.</p>}
      </div>
    </Card>
  )
}

function PasswordCard() {
  const { register, handleSubmit, setError, reset, formState } = useForm<PasswordForm>({ resolver: zodResolver(passwordSchema), defaultValues: { current: '', password: '', confirmation: '' } })
  const e = formState.errors
  const m = useMutation({
    mutationFn: (v: PasswordForm) => api.post<void>('/me/password', { current: v.current, password: v.password }),
    onSuccess: () => {
      reset()
      toast('Mot de passe modifié. Vos autres sessions ont été fermées.')
    },
    onError: (err) => {
      if (isApiError(err) && Object.keys(err.fieldErrors).length) for (const [k, msgs] of Object.entries(err.fieldErrors)) setError(k as keyof PasswordForm, { message: msgs[0] })
      else toast(errorMessage(err), 'error')
    },
  })
  const field = (id: keyof PasswordForm, label: string, autoComplete: string) => (
    <div>
      <Label htmlFor={`pw-${id}`}>{label}</Label>
      <Input id={`pw-${id}`} type="password" autoComplete={autoComplete} className="mt-1 h-11" aria-invalid={!!e[id]} aria-describedby={`pw-${id}-err`} {...register(id)} />
      <FieldError id={`pw-${id}-err`} message={e[id]?.message} />
    </div>
  )
  return (
    <Card aria-labelledby="pw-title">
      <CardHeader titleId="pw-title" title="Mot de passe" />
      <form noValidate onSubmit={handleSubmit((v) => m.mutate(v))} className="space-y-3 px-5 pb-5">
        {field('current', 'Mot de passe actuel', 'current-password')}
        {field('password', 'Nouveau mot de passe', 'new-password')}
        {field('confirmation', 'Confirmation', 'new-password')}
        <p className="text-xs text-ink-3">12 caractères minimum ; les mots de passe connus comme compromis sont refusés.</p>
        <Button type="submit" disabled={m.isPending}>
          Modifier le mot de passe
        </Button>
      </form>
    </Card>
  )
}

function SessionsCard() {
  const qc = useQueryClient()
  const query = useQuery({ queryKey: ['me', 'sessions'], queryFn: ({ signal }) => api.get<{ data: SessionInfo[] }>('/me/sessions', undefined, signal).then((r) => r.data) })
  const revoke = useMutation({
    mutationFn: (s: SessionInfo) => api.delete<void>(`/me/sessions/${s.id}`),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['me', 'sessions'] })
      toast('Session fermée.')
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  return (
    <Card aria-labelledby="sess-title" className="lg:col-span-2">
      <CardHeader titleId="sess-title" title="Sessions actives" action={<span className="text-xs text-ink-3">expiration après 30 min d’inactivité</span>} />
      {query.isPending ? (
        <Loading />
      ) : query.isError ? (
        <ErrorState error={query.error} onRetry={() => void query.refetch()} />
      ) : (
        <ul className="border-t border-line">
          {query.data.map((s) => (
            <li key={s.id} className="flex flex-wrap items-center gap-4 border-b border-line px-5 py-3 last:border-b-0">
              <Laptop className="size-5 text-ink-3" aria-hidden />
              <div className="min-w-0 flex-1">
                <div className="font-medium">
                  {s.device} {s.current && <Badge tone="success">Session actuelle</Badge>}
                </div>
                <div className="text-sm text-ink-3">
                  <span className="ref">{s.ip}</span> · dernière activité {formatDateTime(s.last_active_at)}
                </div>
              </div>
              {!s.current && (
                <Button variant="outline" size="sm" onClick={() => revoke.mutate(s)} disabled={revoke.isPending}>
                  <LogOut /> Fermer
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
