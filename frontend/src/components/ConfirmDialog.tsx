import { zodResolver } from '@hookform/resolvers/zod'
import { type ReactNode } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Label, Textarea } from '@/components/ui/input'
import { zx } from '@/lib/forms'

const withReason = z.object({ reason: zx.reason() })
const withoutReason = z.object({ reason: z.string() })
type Form = { reason: string }

/** Confirmation obligatoire, avec motif saisi pour les actions sensibles (CDC §4.3). */
export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  description,
  confirmLabel,
  requireReason = false,
  danger = false,
  pending = false,
  onConfirm,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: ReactNode
  description?: ReactNode
  confirmLabel?: string
  requireReason?: boolean
  danger?: boolean
  pending?: boolean
  onConfirm: (reason: string) => void
}) {
  const { t } = useTranslation()
  const { register, handleSubmit, reset, formState } = useForm<Form>({ resolver: zodResolver(requireReason ? withReason : withoutReason), defaultValues: { reason: '' } })
  const error = formState.errors.reason?.message

  return (
    <Dialog
      open={open}
      onOpenChange={(o) => {
        onOpenChange(o)
        if (!o) reset()
      }}
    >
      <DialogContent title={title} description={description}>
        <form noValidate onSubmit={handleSubmit((v) => onConfirm(v.reason.trim()))}>
          {requireReason && (
            <div className="mb-4">
              <Label htmlFor="confirm-reason">{t('common.reason')}</Label>
              <Textarea id="confirm-reason" className="mt-1" aria-invalid={!!error} aria-describedby="confirm-reason-err" {...register('reason')} />
              <FieldError id="confirm-reason-err" message={error} />
            </div>
          )}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => onOpenChange(false)}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" variant={danger ? 'danger' : 'primary'} disabled={pending}>
              {confirmLabel ?? t('common.confirm')}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
