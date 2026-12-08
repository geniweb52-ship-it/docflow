import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ChartNoAxesColumnIncreasing, CircleCheck, CircleHelp, Eye, EyeOff, Landmark, LockKeyhole, LogIn, Search, ShieldCheck, UserRound } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { z } from 'zod'
import { Button } from '@/components/ui/button'
import { applyApiErrors, msg } from '@/lib/forms'
import { FieldError, Input, Label } from '@/components/ui/input'
import { errorMessage, isApiError } from '@/lib/api/errors'
import { cn } from '@/lib/utils'
import { acceptInvitation, checkInvitation, login, meQuery, verifyMfa, type InvitationInfo, type InvitationLink } from './api'
import { BrandEmblem } from './BrandEmblem'

const credentialsSchema = z.object({
  username: z.string().trim().min(1, msg('auth.required')),
  password: z.string().min(1, msg('auth.required')),
})
const mfaSchema = z.object({ code: z.string().regex(/^\d{6}$/, msg('auth.mfaFormat')) })

type Credentials = z.infer<typeof credentialsSchema>
type MfaForm = z.infer<typeof mfaSchema>

/** N'accepte qu'un chemin interne comme destination après connexion. */
function safeNext(next: string | null): string {
  return next && next.startsWith('/') && !next.startsWith('//') ? next : '/'
}

const NAVY = 'bg-[#0a2560]'
/** Espacements et hauteurs en clamp(min, vh, max) : la page tient dans l'écran, sans défilement, de 640 à 1200 px de haut. */
const GAP = 'mt-[clamp(0.5rem,2.2vh,1.5rem)]'
const FIELD = 'h-[clamp(2.5rem,5vh,3.25rem)] rounded-lg border-[#c9d6ea] pl-12 text-[clamp(0.9375rem,1.7vh,1rem)] transition-[border-color,box-shadow] duration-200 placeholder:text-ink-3 hover:border-[#9fb8de]'
const SUBMIT =
  'mt-[clamp(0.875rem,2.6vh,1.75rem)] h-[clamp(2.5rem,5vh,3.25rem)] w-full gap-3 rounded-lg bg-[#0b57d0] text-[clamp(1rem,1.9vh,1.125rem)] font-semibold shadow-[0_6px_16px_-6px_rgba(11,87,208,0.55)] transition-[background-color,transform,box-shadow] duration-200 hover:bg-[#0846a8] hover:shadow-[0_8px_20px_-6px_rgba(11,87,208,0.6)] active:scale-[0.99]'
/** Apparition douce, désactivée si l'utilisateur préfère réduire les animations. */
const RISE = 'motion-safe:animate-[login-rise_0.6s_cubic-bezier(0.22,1,0.36,1)_both]'
const SUPPORT = 'mailto:support-docflow@dcs.sn'

export default function LoginPage() {
  const [step, setStep] = useState<'credentials' | 'mfa'>('credentials')

  return (
    <AuthLayout stepKey={step}>
      {step === 'credentials' ? <CredentialsForm onMfa={() => setStep('mfa')} /> : <MfaFormView onBack={() => setStep('credentials')} />}
    </AuthLayout>
  )
}

/** Cadre des écrans publics (connexion, invitation) : panneau de marque, emblème, aide et pied de page. */
function AuthLayout({ stepKey, children }: { stepKey: string; children: ReactNode }) {
  const { t } = useTranslation()

  return (
    <div className="flex h-dvh flex-col overflow-hidden bg-white">
      <div className="grid min-h-0 flex-1 lg:grid-cols-2">
        <BrandPanel />

        {/* Le défilement ne sert qu'en dernier recours (téléphone avec clavier ouvert) */}
        <main className="flex min-h-0 flex-col overflow-y-auto overscroll-contain px-6 py-[clamp(1rem,3vh,2.5rem)] [scrollbar-width:thin]">
          <div className="m-auto w-full max-w-[28rem] text-center xl:max-w-[30rem]">
            <BrandEmblem className={cn('mx-auto aspect-[5/4] h-[clamp(3rem,11vh,7rem)]', RISE)} />
            <div key={stepKey} className={cn(RISE, 'motion-safe:[animation-delay:60ms]')}>
              {children}
            </div>

            <div className={cn(GAP, RISE, 'flex items-center justify-center gap-2 rounded-lg sm:gap-3 border border-[#c9dbf8] bg-[#eaf2fe] px-4 py-[clamp(0.5rem,1.6vh,0.875rem)] text-[13px] text-ink sm:text-[15px] motion-safe:[animation-delay:120ms]')}>
              <ShieldCheck className="size-5 shrink-0 text-[#0b57d0]" aria-hidden />
              {t('auth.restricted')}
            </div>

            <div className={cn(GAP, 'flex items-center gap-4 text-sm sm:text-[15px]')}>
              <span className="h-px flex-1 bg-line-strong max-sm:hidden" aria-hidden />
              <p className="flex flex-1 items-center justify-center gap-2 sm:flex-none">
                <CircleHelp className="size-5 shrink-0 text-[#0b57d0]" aria-hidden />
                <span>
                  <a href={SUPPORT} className="text-[#0b57d0] underline underline-offset-2 transition-colors hover:text-[#0846a8]">
                    {t('auth.help')}
                  </a>{' '}
                  <a href={SUPPORT} className="text-[#0b57d0] underline underline-offset-2 transition-colors hover:text-[#0846a8]">
                    {t('auth.contactAdmin')}
                  </a>
                </span>
              </p>
              <span className="h-px flex-1 bg-line-strong max-sm:hidden" aria-hidden />
            </div>

            <p className={cn(GAP, 'text-sm text-ink-3 [@media(max-height:720px)]:hidden')}>{t('auth.copyright', { year: new Date().getFullYear() })}</p>
          </div>
        </main>
      </div>

      <footer className={cn(NAVY, 'flex shrink-0 items-center justify-between gap-4 px-6 py-[clamp(0.5rem,1.6vh,0.875rem)] text-sm text-white sm:px-10 max-lg:[@media(max-height:700px)]:hidden')}>
        <p className="flex items-center gap-3">
          <Landmark className="size-6 shrink-0" aria-hidden />
          {t('auth.orgName')}
        </p>
        <p className="hidden border-l border-white/30 pl-6 italic md:block">{t('auth.slogan')}</p>
      </footer>
    </div>
  )
}

/** Panneau de marque (grand écran) : logo, accroche, photo des rayonnages, points forts. */
function BrandPanel() {
  const { t } = useTranslation()
  const features = [
    { icon: ShieldCheck, label: t('auth.featureSecurity') },
    { icon: Search, label: t('auth.featureSearch') },
    { icon: ChartNoAxesColumnIncreasing, label: t('auth.featureTrace') },
    { icon: CircleCheck, label: t('auth.featureCompliance') },
  ]
  return (
    <aside className={cn(NAVY, 'relative hidden overflow-hidden text-white lg:flex lg:flex-col')}>
      {/* Photo des rayonnages, fondue dans le bleu nuit */}
      <div className="absolute inset-x-0 bottom-0 h-[68%] bg-[url(/login-archives.jpg)] bg-cover bg-center motion-safe:animate-[login-zoom_18s_ease-out_both]" aria-hidden />
      <div className="absolute inset-0 bg-[linear-gradient(to_bottom,#0a2560_0%,#0a2560_34%,rgba(10,37,96,0.25)_58%,rgba(10,37,96,0.55)_82%,#0a2560_100%)]" aria-hidden />

      <div className="relative flex min-h-0 flex-1 flex-col px-[clamp(2rem,3.6vw,4rem)] pt-[clamp(1.5rem,6vh,3.5rem)] pb-[clamp(1rem,4vh,2.5rem)]">
        <div className={cn('flex items-center gap-6', RISE)}>
          <BrandEmblem className="aspect-[5/4] h-[clamp(4.5rem,11vh,7rem)]" />
          <p className="text-[clamp(2.5rem,6.2vh,3.75rem)] leading-[0.95] font-bold tracking-[-0.02em]">
            {t('auth.brandShort')}
            <br />
            <span className="text-[#4a9bff]">{t('auth.brandProduct')}</span>
          </p>
        </div>
        <span className="mt-[clamp(1rem,3.4vh,2rem)] block h-[3px] w-36 rounded-full bg-[#4a9bff]" aria-hidden />
        <h1 className={cn('mt-[clamp(1rem,3.4vh,2rem)] text-[clamp(1.5rem,3.4vh,2rem)] leading-snug font-semibold whitespace-pre-line text-white italic', RISE, 'motion-safe:[animation-delay:120ms]')}>{t('auth.heroTagline')}</h1>

        <ul aria-label={t('auth.features')} className={cn('mt-auto grid grid-cols-4 pt-6 pr-20 xl:pr-28', RISE, 'motion-safe:[animation-delay:220ms]')}>
          {features.map(({ icon: Icon, label }) => (
            <li key={label} className="flex flex-col items-center gap-2 border-l border-white/35 px-1 text-center text-[clamp(0.75rem,1.05vw,0.9375rem)] leading-tight font-semibold first:border-l-0">
              <Icon className="size-[clamp(1.75rem,4vh,2.25rem)] text-[#4a9bff]" strokeWidth={1.8} aria-hidden />
              {label}
            </li>
          ))}
        </ul>
      </div>

      {/* Bord courbe vers le formulaire */}
      <svg className="absolute inset-y-0 -right-px h-full w-20 xl:w-28" viewBox="0 0 100 1000" preserveAspectRatio="none" aria-hidden>
        <path d="M66 0C34 330 58 690 8 1000" fill="none" stroke="#2f7bf0" strokeWidth="14" vectorEffect="non-scaling-stroke" />
        <path d="M80 0C48 330 72 690 22 1000" fill="none" stroke="#8fc0ff" strokeWidth="8" vectorEffect="non-scaling-stroke" />
        <path d="M90 0C58 330 82 690 32 1000L100 1000L100 0Z" fill="#fff" />
      </svg>
    </aside>
  )
}

function useFinishLogin() {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  return async () => {
    await queryClient.invalidateQueries({ queryKey: meQuery.queryKey })
    await queryClient.fetchQuery(meQuery)
    navigate(safeNext(params.get('next')), { replace: true })
  }
}

function CredentialsForm({ onMfa }: { onMfa: () => void }) {
  const { t } = useTranslation()
  const finish = useFinishLogin()
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Credentials>({ resolver: zodResolver(credentialsSchema) })

  const onSubmit = handleSubmit(async ({ username, password }) => {
    setFormError(null)
    try {
      const res = await login(username, password)
      if (res.mfa_required) onMfa()
      else await finish()
    } catch (e) {
      // Message neutre : on ne dit pas si l'identifiant existe (CDC §6.1)
      setFormError(isApiError(e) && e.status === 429 ? e.problem.detail ?? t('auth.failed') : t('auth.failed'))
    }
  })

  const [showPassword, setShowPassword] = useState(false)

  return (
    <form onSubmit={onSubmit} noValidate>
      <h2 className="mt-[clamp(0.75rem,2.4vh,1.5rem)] text-[clamp(1.625rem,3.8vh,2.125rem)] leading-tight font-bold tracking-[-0.02em] text-[#0a1f4d]">
        {t('auth.welcome')} <span className="whitespace-nowrap text-[#0b57d0]">{t('app.productName')}</span>
      </h2>
      <p className="mt-[clamp(0.375rem,1.2vh,0.75rem)] text-[clamp(1rem,2.2vh,1.25rem)] text-ink-2 max-sm:text-[15px]">{t('auth.subtitle')}</p>

      {formError && (
        <div role="alert" className="mt-6 rounded-md bg-danger-soft px-3 py-2.5 text-left text-sm text-danger">
          {formError}
        </div>
      )}

      <div className="mt-[clamp(1rem,3.4vh,2rem)] text-left">
        <Label htmlFor="username" className="sr-only">
          {t('auth.username')}
        </Label>
        <div className="relative">
          <UserRound className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-[#0b57d0]" strokeWidth={1.8} aria-hidden />
          <Input
            id="username"
            autoComplete="username"
            autoCapitalize="none"
            spellCheck={false}
            placeholder={t('auth.username')}
            className={FIELD}
            aria-invalid={!!errors.username}
            aria-describedby={errors.username ? 'username-error' : undefined}
            {...register('username')}
          />
        </div>
        <FieldError id="username-error" message={errors.username?.message} />
      </div>

      <div className="mt-[clamp(0.625rem,2vh,1.25rem)] text-left">
        <Label htmlFor="password" className="sr-only">
          {t('auth.password')}
        </Label>
        <div className="relative">
          <LockKeyhole className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-[#0b57d0]" strokeWidth={1.8} aria-hidden />
          <Input
            id="password"
            type={showPassword ? 'text' : 'password'}
            autoComplete="current-password"
            placeholder={t('auth.password')}
            className={cn(FIELD, 'pr-14')}
            aria-invalid={!!errors.password}
            aria-describedby={errors.password ? 'password-error' : undefined}
            {...register('password')}
          />
          <button
            type="button"
            onClick={() => setShowPassword((v) => !v)}
            aria-pressed={showPassword}
            aria-label={showPassword ? t('auth.hidePassword') : t('auth.showPassword')}
            className="absolute top-1/2 right-3 flex size-10 -translate-y-1/2 items-center justify-center rounded-md text-ink-3 hover:bg-paper-hover hover:text-ink"
          >
            {showPassword ? <Eye className="size-5" aria-hidden /> : <EyeOff className="size-5" aria-hidden />}
          </button>
        </div>
        <FieldError id="password-error" message={errors.password?.message} />
      </div>

      <Button type="submit" size="lg" className={SUBMIT} disabled={isSubmitting}>
        <LogIn className="size-5!" aria-hidden />
        {t('auth.submit')}
      </Button>
    </form>
  )
}

function MfaFormView({ onBack }: { onBack: () => void }) {
  const { t } = useTranslation()
  const finish = useFinishLogin()
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<MfaForm>({ resolver: zodResolver(mfaSchema) })

  const onSubmit = handleSubmit(async ({ code }) => {
    try {
      await verifyMfa(code)
      await finish()
    } catch (e) {
      // 429 : trop d'essais, il faut attendre ; ce n'est pas le code qui est faux
      setError('code', { message: isApiError(e) && e.status === 429 ? (e.problem.detail ?? t('auth.mfaFailed')) : t('auth.mfaFailed') })
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate>
      <h2 className="mt-[clamp(0.75rem,2.4vh,1.5rem)] text-[clamp(1.5rem,3.4vh,1.75rem)] leading-tight font-bold tracking-[-0.02em] text-[#0a1f4d]">{t('auth.mfaTitle')}</h2>
      <p className="mt-[clamp(0.375rem,1.2vh,0.75rem)] text-[clamp(1rem,2vh,1.125rem)] text-ink-2">{t('auth.mfaSubtitle')}</p>
      <div className="mt-[clamp(1rem,3vh,2rem)] text-left">
        <Label htmlFor="code">{t('auth.mfaCode')}</Label>
        <Input
          id="code"
          inputMode="numeric"
          autoComplete="one-time-code"
          maxLength={6}
          autoFocus
          className="mt-2 h-[clamp(2.5rem,5vh,3.25rem)] rounded-lg border-[#c9d6ea] text-center font-mono text-2xl tracking-[0.5em]"
          aria-invalid={!!errors.code}
          aria-describedby={errors.code ? 'code-error' : undefined}
          {...register('code')}
        />
        <FieldError id="code-error" message={errors.code?.message} />
      </div>
      <Button type="submit" size="lg" className={SUBMIT} disabled={isSubmitting}>
        <ShieldCheck className="size-5!" aria-hidden />
        {t('auth.mfaSubmit')}
      </Button>
      <Button variant="link" className="mt-[clamp(0.25rem,1.2vh,1rem)]" onClick={onBack}>
        {t('auth.back')}
      </Button>
    </form>
  )
}

const invitationSchema = z
  .object({
    password: z.string().min(12, '12 caractères minimum.').max(200, '200 caractères maximum.'),
    password_confirmation: z.string(),
  })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Les deux mots de passe ne correspondent pas.' })
type InvitationForm = z.infer<typeof invitationSchema>

/**
 * Page du lien d'invitation (/invitation?email=…&token=…) : le nouvel utilisateur choisit son mot de passe,
 * ce qui active son compte. Le lien est à usage unique et limité dans le temps.
 */
export function InvitationPage() {
  const [params] = useSearchParams()
  const link = { email: params.get('email') ?? '', token: params.get('token') ?? '' }
  const [done, setDone] = useState(false)
  const check = useQuery({
    queryKey: ['invitation', link.email, link.token],
    queryFn: () => checkInvitation(link),
    enabled: !!link.email && !!link.token,
    retry: false,
    staleTime: Infinity,
  })

  let content: ReactNode
  if (!link.email || !link.token || check.isError) {
    content = (
      <InvitationMessage title="Lien d’invitation invalide">
        {isApiError(check.error) && check.error.problem.detail ? check.error.problem.detail : 'Ce lien d’invitation est invalide, expiré ou déjà utilisé. Demandez à un administrateur de vous en renvoyer un.'}
      </InvitationMessage>
    )
  } else if (!check.data) {
    content = <p className="mt-8 text-ink-2">Vérification du lien…</p>
  } else if (done) {
    content = (
      <InvitationMessage title="Votre compte est activé">
        Vous pouvez maintenant vous connecter avec l’identifiant <strong className="text-ink">{check.data.data.username}</strong>.
        {check.data.data.mfa_required && ' À la première connexion, il vous sera demandé d’activer la vérification en deux étapes.'}
      </InvitationMessage>
    )
  } else {
    content = <InvitationFormView link={link} info={check.data.data} onDone={() => setDone(true)} />
  }

  return <AuthLayout stepKey={done ? 'done' : check.status}>{content}</AuthLayout>
}

function InvitationMessage({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div>
      <h2 className="mt-[clamp(0.75rem,2.4vh,1.5rem)] text-[clamp(1.5rem,3.4vh,1.75rem)] leading-tight font-bold tracking-[-0.02em] text-[#0a1f4d]">{title}</h2>
      <p className="mt-[clamp(0.375rem,1.2vh,0.75rem)] text-[clamp(1rem,2vh,1.125rem)] text-ink-2">{children}</p>
      <Button asChild size="lg" className={SUBMIT}>
        <Link to="/login">
          <LogIn className="size-5!" aria-hidden />
          Aller à la connexion
        </Link>
      </Button>
    </div>
  )
}

function InvitationFormView({ link, info, onDone }: { link: InvitationLink; info: InvitationInfo; onDone: () => void }) {
  const [formError, setFormError] = useState<string | null>(null)
  const [showPassword, setShowPassword] = useState(false)
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<InvitationForm>({ resolver: zodResolver(invitationSchema) })

  const onSubmit = handleSubmit(async ({ password, password_confirmation }) => {
    setFormError(null)
    try {
      await acceptInvitation(link, password, password_confirmation)
      onDone()
    } catch (e) {
      if (!applyApiErrors(e, setError)) setFormError(errorMessage(e))
    }
  })

  const field = (name: keyof InvitationForm, label: string) => (
    <div className="mt-[clamp(0.625rem,2vh,1.25rem)] text-left">
      <Label htmlFor={name}>{label}</Label>
      <div className="relative mt-1.5">
        <LockKeyhole className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-[#0b57d0]" strokeWidth={1.8} aria-hidden />
        <Input
          id={name}
          type={showPassword ? 'text' : 'password'}
          autoComplete="new-password"
          className={FIELD}
          aria-invalid={!!errors[name]}
          aria-describedby={errors[name] ? `${name}-error` : undefined}
          {...register(name)}
        />
      </div>
      <FieldError id={`${name}-error`} message={errors[name]?.message} />
    </div>
  )

  return (
    <form onSubmit={onSubmit} noValidate>
      <h2 className="mt-[clamp(0.75rem,2.4vh,1.5rem)] text-[clamp(1.5rem,3.4vh,1.75rem)] leading-tight font-bold tracking-[-0.02em] text-[#0a1f4d]">Bienvenue, {info.name}</h2>
      <p className="mt-[clamp(0.375rem,1.2vh,0.75rem)] text-[clamp(1rem,2vh,1.125rem)] text-ink-2">
        Choisissez le mot de passe de votre compte <strong className="text-ink">{info.username}</strong>.
      </p>

      {formError && (
        <div role="alert" className="mt-6 rounded-md bg-danger-soft px-3 py-2.5 text-left text-sm text-danger">
          {formError}
        </div>
      )}

      {field('password', 'Nouveau mot de passe')}
      {field('password_confirmation', 'Confirmer le mot de passe')}
      <div className="mt-2 flex items-center justify-between gap-3 text-left text-sm text-ink-3">
        <span>12 caractères minimum ; évitez un mot de passe déjà utilisé ailleurs.</span>
        <button type="button" onClick={() => setShowPassword((v) => !v)} aria-pressed={showPassword} className="shrink-0 text-[#0b57d0] underline underline-offset-2">
          {showPassword ? 'Masquer' : 'Afficher'}
        </button>
      </div>

      <Button type="submit" size="lg" className={SUBMIT} disabled={isSubmitting}>
        <ShieldCheck className="size-5!" aria-hidden />
        Activer mon compte
      </Button>
    </form>
  )
}
