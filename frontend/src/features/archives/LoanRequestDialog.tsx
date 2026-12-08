import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Textarea } from '@/components/ui/input'
import { errorMessage } from '@/lib/api/errors'
import { applyApiErrors } from '@/lib/forms'
import { requestLoan } from './api'
import { loanRequestSchema, type LoanRequestForm } from './schemas'


/** Demande de prêt d'une boîte ou d'un dossier (PHY-006). */
export function LoanRequestDialog({
  target,
  description,
  onClose,
  onDone,
}: {
  target: { box_id: string } | { folder_id: string }
  description: string
  onClose: () => void
  onDone?: () => void
}) {
  const { register, handleSubmit, setError, formState } = useForm<LoanRequestForm>({ resolver: zodResolver(loanRequestSchema), defaultValues: { reason: '', due_at: '' } })
  const e = formState.errors
  const m = useMutation({
    mutationFn: (v: LoanRequestForm) => requestLoan({ ...target, ...v }),
    onSuccess: () => onDone?.(),
    onError: (err) => applyApiErrors(err, setError),
  })
  const globalError = m.isError && !e.reason && !e.due_at

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Demander un prêt" description={description}>
        {m.isSuccess ? (
          <div className="space-y-4">
            <p role="status" className="rounded-md bg-success-soft p-3 text-sm text-success">
              Demande <span className="ref">{m.data.reference}</span> envoyée au responsable des archives.
            </p>
            <div className="flex justify-end">
              <Button onClick={onClose}>Fermer</Button>
            </div>
          </div>
        ) : (
          <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => m.mutate(v))}>
            <div>
              <Label htmlFor="loan-reason">Motif de la demande</Label>
              <Textarea id="loan-reason" className="mt-1" aria-invalid={!!e.reason} aria-describedby="loan-reason-err" {...register('reason')} />
              <FieldError id="loan-reason-err" message={e.reason?.message} />
            </div>
            <div>
              <Label htmlFor="loan-due">Retour prévu le</Label>
              <Input id="loan-due" type="date" className="mt-1 h-11" aria-invalid={!!e.due_at} aria-describedby="loan-due-err" {...register('due_at')} />
              <FieldError id="loan-due-err" message={e.due_at?.message} />
            </div>
            {globalError && (
              <p role="alert" className="text-sm text-danger">
                {errorMessage(m.error)}
              </p>
            )}
            <div className="flex justify-end gap-2">
              <Button variant="outline" onClick={onClose}>
                Annuler
              </Button>
              <Button type="submit" disabled={m.isPending}>
                Envoyer la demande
              </Button>
            </div>
          </form>
        )}
      </DialogContent>
    </Dialog>
  )
}
