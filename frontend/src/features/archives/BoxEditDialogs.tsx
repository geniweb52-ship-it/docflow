import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select, Textarea } from '@/components/ui/input'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import type { Box, BoxStatus } from '@/lib/api/types'
import { applyApiErrors } from '@/lib/forms'

const editSchema = z
  .object({
    title: z.string().trim().min(5, 'Intitulé obligatoire (5 caractères minimum).'),
    typology: z.string().trim().min(2, 'Typologie obligatoire.'),
    date_from: z.string().min(1, 'Date obligatoire.'),
    date_to: z.string().min(1, 'Date obligatoire.'),
    condition: z.string().trim().min(2, 'État matériel obligatoire.'),
    // Saisie française (virgule) acceptée ; vide = métrage estimé
    linear_meters: z
      .string()
      .trim()
      .refine((v) => v === '' || /^\d{1,4}([.,]\d{1,2})?$/.test(v), 'Métrage invalide (en mètres, ex. 0,12).'),
  })
  .refine((v) => v.date_to >= v.date_from, { path: ['date_to'], message: 'La date de fin doit suivre la date de début.' })
type EditForm = z.infer<typeof editSchema>

/** Modification de la description d'une boîte (PHY-002) : chaque changement est journalisé « ancien → nouveau ». */
export function EditBoxDialog({ box, onClose }: { box: Box; onClose: () => void }) {
  const qc = useQueryClient()
  const { register, handleSubmit, setError, formState } = useForm<EditForm>({
    resolver: zodResolver(editSchema),
    defaultValues: {
      title: box.title,
      typology: box.typology,
      date_from: box.date_from,
      date_to: box.date_to,
      condition: box.condition,
      linear_meters: box.linear_meters === null ? '' : String(box.linear_meters).replace('.', ','),
    },
  })
  const e = formState.errors
  const mutation = useMutation({
    mutationFn: (v: EditForm) =>
      api.patch<{ data: Box }>(`/boxes/${box.id}`, { ...v, linear_meters: v.linear_meters === '' ? null : Number(v.linear_meters.replace(',', '.')) }),
    onSuccess: (r) => {
      qc.setQueryData(['boxes', box.id], r.data)
      void qc.invalidateQueries({ queryKey: ['boxes', 'list'] })
      toast(`Boîte ${box.reference} modifiée.`)
      onClose()
    },
    onError: (err) => {
      if (!applyApiErrors(err, setError)) toast(errorMessage(err), 'error')
    },
  })
  const field = (id: keyof EditForm, label: string, type = 'text', hint?: string) => (
    <div>
      <Label htmlFor={`eb-${id}`}>{label}</Label>
      <Input id={`eb-${id}`} type={type} className="mt-1 h-11" aria-invalid={!!e[id]} aria-describedby={`eb-${id}-err`} {...register(id)} />
      {hint && <p className="mt-1 text-xs text-ink-3">{hint}</p>}
      <FieldError id={`eb-${id}-err`} message={e[id]?.message} />
    </div>
  )
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Modifier ${box.reference}`} description="Le service, la confidentialité et l’emplacement ne se changent pas ici (emplacement : « Déplacer »)." className="max-w-xl">
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => mutation.mutate(v))}>
          {field('title', 'Intitulé')}
          {field('typology', 'Typologie')}
          <div className="grid gap-4 sm:grid-cols-2">
            {field('date_from', 'Date de début', 'date')}
            {field('date_to', 'Date de fin', 'date')}
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            {field('condition', 'État matériel')}
            {field('linear_meters', 'Métrage linéaire (m)', 'text', 'Vide : estimé d’après le nombre de dossiers.')}
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              Enregistrer
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}

const statusSchema = z.object({
  status: z.string().min(1, 'Choisissez un état.'),
  reason: z.string().trim().min(5, 'Indiquez le motif (5 caractères minimum).'),
})
type StatusForm = z.infer<typeof statusSchema>

/** Changement d'état contrôlé (PHY-008) : seuls les états permis depuis l'état actuel sont proposés. */
export function BoxStatusDialog({ box, onClose }: { box: Box; onClose: () => void }) {
  const qc = useQueryClient()
  const { register, handleSubmit, setError, formState } = useForm<StatusForm>({
    resolver: zodResolver(statusSchema),
    defaultValues: { status: box.allowed_statuses[0]?.value ?? '', reason: '' },
  })
  const e = formState.errors
  const mutation = useMutation({
    mutationFn: (v: StatusForm) => api.post<{ data: Box }>(`/boxes/${box.id}/status`, { status: v.status as BoxStatus, reason: v.reason }),
    onSuccess: (r) => {
      qc.setQueryData(['boxes', box.id], r.data)
      void qc.invalidateQueries({ queryKey: ['boxes', 'list'] })
      toast(`État de ${box.reference} modifié.`)
      onClose()
    },
    onError: (err) => {
      if (!applyApiErrors(err, setError)) toast(errorMessage(err), 'error')
    },
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Changer l’état de ${box.reference}`} description="Le changement et son motif sont enregistrés dans le journal d’audit." className="max-w-lg">
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => mutation.mutate(v))}>
          <div>
            <Label htmlFor="bs-status">Nouvel état</Label>
            <Select id="bs-status" className="mt-1 h-11 w-full" aria-invalid={!!e.status} aria-describedby="bs-status-err" {...register('status')}>
              {box.allowed_statuses.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                </option>
              ))}
            </Select>
            <FieldError id="bs-status-err" message={e.status?.message} />
          </div>
          <div>
            <Label htmlFor="bs-reason">Motif</Label>
            <Textarea id="bs-reason" className="mt-1" placeholder="ex. Infestation constatée lors de l’inventaire" aria-invalid={!!e.reason} aria-describedby="bs-reason-err" {...register('reason')} />
            <FieldError id="bs-reason-err" message={e.reason?.message} />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              Changer l’état
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
