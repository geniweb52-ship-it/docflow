import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Check, ChevronLeft, Loader2 } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { QrScanner } from '@/components/QrScanner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label, Select } from '@/components/ui/input'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { MovementType, ScanResolution } from '@/lib/api/types'
import { MOVEMENT_TYPES } from './schemas'
import { cn } from '@/lib/utils'
import { createMovement, resolveScan } from './api'

const REASONS = [
  'Regroupement par service',
  'Réorganisation du Store',
  'Retour de prêt',
  'Rangement après inventaire',
  'Mise en quarantaine matérielle',
  'Préparation à l’élimination',
]

/** Déplacement d'une boîte : scan de la boîte puis de la tablette de destination (CDC §4.2, PHY-005). */
export default function MovementScanPage() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [params] = useSearchParams()
  const [source, setSource] = useState<ScanResolution | null>(null)
  const [dest, setDest] = useState<ScanResolution | null>(null)
  const [movementType, setMovementType] = useState<MovementType>('transfert')
  const [reason, setReason] = useState(REASONS[0]!)
  const [error, setError] = useState<string | null>(null)
  const [resolving, setResolving] = useState(false)
  const [manualOpen, setManualOpen] = useState(false)
  const preloaded = useRef(false)

  const step: 1 | 2 | 3 = !source ? 1 : !dest ? 2 : 3

  async function handleCode(code: string) {
    if (resolving || step === 3) return
    setError(null)
    setResolving(true)
    try {
      const r = await resolveScan(code)
      if (step === 1) {
        if (r.type !== 'box' && r.type !== 'folder') throw new Error('Ce code n’est pas celui d’une boîte ou d’un dossier.')
        setSource(r)
      } else {
        if (r.type !== 'location') throw new Error('Visez l’étiquette d’une tablette, pas celle d’une boîte.')
        setDest(r)
        navigator.vibrate?.(60)
      }
    } catch (e) {
      // Code non résolu : l'API répond 403 « Code inconnu ou hors de votre périmètre » (sans révéler l'existence de l'objet)
      if (isApiError(e) && e.status === 403) setError(e.problem.detail ?? errorMessage(e))
      else setError(e instanceof Error && !('status' in e) ? e.message : errorMessage(e))
    } finally {
      setResolving(false)
    }
  }

  // Boîte présélectionnée depuis sa fiche (?box=CODE)
  useEffect(() => {
    const code = params.get('box')
    if (code && !preloaded.current) {
      preloaded.current = true
      void handleCode(code)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const mutation = useMutation({
    mutationFn: () =>
      createMovement({
        object_type: source!.type === 'folder' ? 'folder' : 'box',
        object_id: source!.id,
        to_location_code: dest!.reference,
        movement_type: movementType,
        reason,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['movements'] })
      void queryClient.invalidateQueries({ queryKey: ['boxes', source!.id] })
      void queryClient.invalidateQueries({ queryKey: ['reports'] })
    },
  })

  function restart() {
    setSource(null)
    setDest(null)
    setError(null)
    mutation.reset()
  }

  const hint = step === 1 ? 'Visez l’étiquette de la boîte à déplacer' : step === 2 ? 'Visez l’étiquette de la tablette de destination' : 'Vérifiez puis validez le déplacement'

  return (
    <div className="flex h-dvh flex-col bg-ink text-white">
      <header className="relative z-10 flex items-center justify-between px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-3">
        <Link
          to={source && mutation.isSuccess ? `/archives/boites/${source.id}` : '/archives/mouvements'}
          className="flex size-11 items-center justify-center rounded-full bg-white/10 hover:bg-white/15"
          aria-label="Retour"
        >
          <ChevronLeft className="size-5" />
        </Link>
        <h1 className="text-lg font-semibold">Déplacer une boîte</h1>
        <span className="size-11" aria-hidden />
      </header>

      <div className="relative min-h-0 flex-1">
        <QrScanner onScan={(c) => void handleCode(c)} paused={step === 3 || resolving} className="absolute inset-0" />
        <p aria-live="polite" className="absolute inset-x-0 bottom-5 px-6 text-center text-white/85">
          {resolving ? (
            <span className="inline-flex items-center gap-2">
              <Loader2 className="size-4 animate-spin" /> Lecture…
            </span>
          ) : (
            hint
          )}
        </p>
      </div>

      <section className="rounded-t-3xl bg-paper-surface px-5 pt-6 pb-[max(1.25rem,env(safe-area-inset-bottom))] text-ink">
        {mutation.isSuccess ? (
          <div className="space-y-4">
            <p role="status" className="rounded-md bg-success-soft p-3 text-sm text-success">
              <span className="ref font-semibold">{source!.reference}</span> déplacée vers {dest!.label}.
            </p>
            <div className="grid grid-cols-2 gap-3">
              <Button variant="outline" size="lg" onClick={restart}>
                Nouveau
              </Button>
              <Button size="lg" onClick={() => navigate(`/archives/boites/${source!.id}`)}>
                Voir la fiche
              </Button>
            </div>
          </div>
        ) : (
          <>
            <ol className="space-y-4">
              <StepRow n={1} done={!!source} active={step === 1} label="Boîte scannée">
                {source ? (
                  <>
                    <div className="ref text-base font-semibold">{source.reference}</div>
                    <div className="text-sm text-ink-2">
                      {source.label}
                      {source.location_label && ` · ${source.location_label}`}
                    </div>
                  </>
                ) : (
                  <span className="font-medium text-brand">En attente du scan…</span>
                )}
              </StepRow>
              <StepRow n={2} done={!!dest} active={step === 2} label="Destination">
                {dest ? (
                  <div className="font-semibold">{dest.label}</div>
                ) : (
                  <span className={cn('font-medium', step === 2 ? 'text-brand' : 'text-ink-3')}>En attente du scan…</span>
                )}
              </StepRow>
            </ol>

            {error && (
              <p role="alert" className="mt-4 rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                {error}
              </p>
            )}
            {mutation.isError && (
              <p role="alert" className="mt-4 rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                {errorMessage(mutation.error)}
              </p>
            )}

            <div className="mt-5">
              <Label htmlFor="movement-type">Type de mouvement</Label>
              <Select id="movement-type" value={movementType} onChange={(e) => setMovementType(e.target.value as MovementType)} className="mt-2 h-14 w-full text-base">
                {MOVEMENT_TYPES.map((t) => (
                  <option key={t.value} value={t.value}>
                    {t.label}
                  </option>
                ))}
              </Select>
            </div>

            <div className="mt-4">
              <Label htmlFor="reason">Motif du déplacement</Label>
              <Select id="reason" value={reason} onChange={(e) => setReason(e.target.value)} className="mt-2 h-14 w-full text-base">
                {REASONS.map((r) => (
                  <option key={r}>{r}</option>
                ))}
              </Select>
            </div>

            <div className="mt-4 grid grid-cols-2 gap-3">
              <Button variant="outline" size="lg" className="h-14" onClick={() => setManualOpen(true)} disabled={step === 3}>
                Saisir le code
              </Button>
              <Button size="lg" className="h-14" disabled={step !== 3 || mutation.isPending} onClick={() => mutation.mutate()}>
                Valider
              </Button>
            </div>
            {(source || dest) && (
              <button type="button" onClick={restart} className="mt-3 w-full text-center text-sm text-brand">
                Recommencer
              </button>
            )}
          </>
        )}
      </section>

      <ManualCodeDialog
        open={manualOpen}
        onOpenChange={setManualOpen}
        label={step === 1 ? 'Code de la boîte' : 'Code de la tablette'}
        placeholder={step === 1 ? 'ex. BOX-A03-T2-0030' : 'ex. A-R03-T2'}
        onSubmit={(code) => {
          setManualOpen(false)
          void handleCode(code)
        }}
      />
    </div>
  )
}

function StepRow({ n, done, active, label, children }: { n: number; done: boolean; active: boolean; label: string; children: React.ReactNode }) {
  return (
    <li className="flex gap-4" aria-current={active ? 'step' : undefined}>
      <span
        aria-hidden
        className={cn(
          'flex size-10 shrink-0 items-center justify-center rounded-full border-2 font-semibold',
          done ? 'border-success bg-success text-white' : active ? 'border-brand text-brand' : 'border-line-strong text-ink-3',
        )}
      >
        {done ? <Check className="size-5" /> : n}
      </span>
      <div className="min-w-0">
        <div className="text-sm text-ink-3">{label}</div>
        {children}
      </div>
    </li>
  )
}

function ManualCodeDialog({
  open,
  onOpenChange,
  label,
  placeholder,
  onSubmit,
}: {
  open: boolean
  onOpenChange: (o: boolean) => void
  label: string
  placeholder: string
  onSubmit: (code: string) => void
}) {
  const [code, setCode] = useState('')
  return (
    <Dialog open={open} onOpenChange={(o) => (onOpenChange(o), o || setCode(''))}>
      <DialogContent title="Saisir le code" description="Utilisez cette saisie si l’étiquette est illisible ou la caméra indisponible.">
        <form
          onSubmit={(e) => {
            e.preventDefault()
            if (code.trim()) onSubmit(code.trim().toUpperCase())
            setCode('')
          }}
          className="space-y-4"
        >
          <div>
            <Label htmlFor="manual-code">{label}</Label>
            <Input id="manual-code" autoFocus autoCapitalize="characters" spellCheck={false} placeholder={placeholder} value={code} onChange={(e) => setCode(e.target.value)} className="ref mt-1" />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => onOpenChange(false)}>
              Annuler
            </Button>
            <Button type="submit" disabled={!code.trim()}>
              Valider
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
