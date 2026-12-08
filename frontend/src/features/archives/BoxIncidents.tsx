import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { PermissionGate } from '@/components/PermissionGate'
import { toast } from '@/components/toast'
import { Badge, type BadgeTone } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Label, Select, Textarea } from '@/components/ui/input'
import { useCan } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import type { Box, BoxIncident } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { applyApiErrors } from '@/lib/forms'

const TYPES: [string, string][] = [
  ['humidite', 'Humidité'],
  ['poussiere', 'Poussière'],
  ['dechirure', 'Déchirure'],
  ['infestation', 'Infestation'],
  ['emballage', 'Emballage défectueux'],
  ['autre', 'Autre'],
]
const SEVERITIES: [string, string][] = [
  ['mineure', 'Mineure'],
  ['majeure', 'Majeure'],
  ['critique', 'Critique'],
]
const SEVERITY_TONE: Record<string, BadgeTone> = { mineure: 'neutral', majeure: 'warning', critique: 'danger' }

/** Fiches d'incident matériel d'une boîte (PHY-009) : signalement, suivi et clôture. */
export function BoxIncidentsCard({ box }: { box: Box }) {
  const [reportOpen, setReportOpen] = useState(false)
  const [resolving, setResolving] = useState<BoxIncident | null>(null)
  const canEdit = useCan('box.update') && box.status !== 'eliminee'
  const open = box.incidents.filter((i) => i.status === 'ouverte').length

  return (
    <Card aria-labelledby="incidents-title">
      <CardHeader
        titleId="incidents-title"
        title={open > 0 ? `Incidents matériels (${open} ouvert${open > 1 ? 's' : ''})` : 'Incidents matériels'}
        action={
          canEdit && (
            <Button variant="outline" size="sm" onClick={() => setReportOpen(true)}>
              <AlertTriangle /> Signaler un incident
            </Button>
          )
        }
      />
      {box.incidents.length === 0 ? (
        <p className="px-5 pb-5 text-sm text-ink-3">Aucun incident signalé (humidité, poussière, déchirure, infestation, emballage…).</p>
      ) : (
        <ul className="divide-y divide-line">
          {box.incidents.map((i) => (
            <li key={i.id} className="space-y-1 px-5 py-3">
              <div className="flex flex-wrap items-center gap-2">
                <span className="ref text-sm font-medium">{i.reference}</span>
                <Badge tone={SEVERITY_TONE[i.severity] ?? 'neutral'}>{i.severity_label}</Badge>
                <span className="text-sm font-medium">{i.type_label}</span>
                {i.folder && <span className="text-xs text-ink-3">· dossier {i.folder.reference}</span>}
                <Badge tone={i.status === 'ouverte' ? 'warning' : 'success'} className="ml-auto">
                  {i.status_label}
                </Badge>
              </div>
              <p className="text-sm whitespace-pre-line">{i.description}</p>
              {i.immediate_action && <p className="text-sm text-ink-2">Mesure immédiate : {i.immediate_action}</p>}
              <p className="text-xs text-ink-3">
                Signalé le {formatDateTime(i.reported_at)} par {i.reported_by}
              </p>
              {i.status === 'traitee' ? (
                <p className="text-sm text-ink-2">
                  Traité le {formatDateTime(i.resolved_at!)} par {i.resolved_by} : {i.resolution}
                </p>
              ) : (
                <PermissionGate permission="box.update">
                  <Button variant="ghost" size="sm" onClick={() => setResolving(i)}>
                    Clore la fiche
                  </Button>
                </PermissionGate>
              )}
            </li>
          ))}
        </ul>
      )}
      {reportOpen && <ReportIncidentDialog box={box} onClose={() => setReportOpen(false)} />}
      {resolving && <ResolveIncidentDialog box={box} incident={resolving} onClose={() => setResolving(null)} />}
    </Card>
  )
}

const reportSchema = z.object({
  type: z.string().min(1, 'Choisissez la nature de l’incident.'),
  severity: z.string().min(1, 'Choisissez la gravité.'),
  folder_id: z.string(),
  description: z.string().trim().min(5, 'Décrivez l’incident (5 caractères minimum).').max(2000),
  immediate_action: z.string().trim().max(1000),
})
type ReportForm = z.infer<typeof reportSchema>

function useRefreshBox(box: Box) {
  const qc = useQueryClient()
  return () => {
    void qc.invalidateQueries({ queryKey: ['boxes', box.id] })
    void qc.invalidateQueries({ queryKey: ['boxes', 'list'] })
  }
}

function ReportIncidentDialog({ box, onClose }: { box: Box; onClose: () => void }) {
  const refresh = useRefreshBox(box)
  const { register, handleSubmit, setError, formState } = useForm<ReportForm>({
    resolver: zodResolver(reportSchema),
    defaultValues: { type: 'humidite', severity: 'mineure', folder_id: '', description: '', immediate_action: '' },
  })
  const e = formState.errors
  const mutation = useMutation({
    mutationFn: (v: ReportForm) =>
      api.post<{ data: BoxIncident }>(`/boxes/${box.id}/incidents`, { ...v, folder_id: v.folder_id || null, immediate_action: v.immediate_action || null }),
    onSuccess: (r) => {
      refresh()
      toast(`Fiche ${r.data.reference} ouverte.`)
      onClose()
    },
    onError: (err) => {
      if (!applyApiErrors(err, setError)) toast(errorMessage(err), 'error')
    },
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Signaler un incident sur ${box.reference}`} description="La fiche est rattachée à la boîte et inscrite dans son historique." className="max-w-xl">
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => mutation.mutate(v))}>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="inc-type">Nature</Label>
              <Select id="inc-type" className="mt-1 h-11 w-full" aria-invalid={!!e.type} aria-describedby="inc-type-err" {...register('type')}>
                {TYPES.map(([v, l]) => (
                  <option key={v} value={v}>
                    {l}
                  </option>
                ))}
              </Select>
              <FieldError id="inc-type-err" message={e.type?.message} />
            </div>
            <div>
              <Label htmlFor="inc-severity">Gravité</Label>
              <Select id="inc-severity" className="mt-1 h-11 w-full" aria-invalid={!!e.severity} aria-describedby="inc-severity-err" {...register('severity')}>
                {SEVERITIES.map(([v, l]) => (
                  <option key={v} value={v}>
                    {l}
                  </option>
                ))}
              </Select>
              <FieldError id="inc-severity-err" message={e.severity?.message} />
            </div>
          </div>
          {box.folders.length > 0 && (
            <div>
              <Label htmlFor="inc-folder">Dossier concerné (facultatif)</Label>
              <Select id="inc-folder" className="mt-1 h-11 w-full" aria-invalid={!!e.folder_id} aria-describedby="inc-folder-err" {...register('folder_id')}>
                <option value="">Toute la boîte</option>
                {box.folders.map((f) => (
                  <option key={f.id} value={f.id}>
                    {f.reference} — {f.title}
                  </option>
                ))}
              </Select>
              <FieldError id="inc-folder-err" message={e.folder_id?.message} />
            </div>
          )}
          <div>
            <Label htmlFor="inc-description">Description</Label>
            <Textarea id="inc-description" className="mt-1" placeholder="ex. Traces d’humidité sur le fond de la boîte" aria-invalid={!!e.description} aria-describedby="inc-description-err" {...register('description')} />
            <FieldError id="inc-description-err" message={e.description?.message} />
          </div>
          <div>
            <Label htmlFor="inc-action">Mesure immédiate (facultatif)</Label>
            <Textarea id="inc-action" className="mt-1" placeholder="ex. Boîte isolée, dossiers mis à sécher" aria-invalid={!!e.immediate_action} {...register('immediate_action')} />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              Ouvrir la fiche
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}

const resolveSchema = z.object({ resolution: z.string().trim().min(5, 'Indiquez la mesure prise (5 caractères minimum).').max(2000) })
type ResolveForm = z.infer<typeof resolveSchema>

function ResolveIncidentDialog({ box, incident, onClose }: { box: Box; incident: BoxIncident; onClose: () => void }) {
  const refresh = useRefreshBox(box)
  const { register, handleSubmit, setError, formState } = useForm<ResolveForm>({ resolver: zodResolver(resolveSchema), defaultValues: { resolution: '' } })
  const mutation = useMutation({
    mutationFn: (v: ResolveForm) => api.post<{ data: BoxIncident }>(`/incidents/${incident.id}/resolve`, v),
    onSuccess: () => {
      refresh()
      toast(`Fiche ${incident.reference} close.`)
      onClose()
    },
    onError: (err) => {
      if (!applyApiErrors(err, setError)) toast(errorMessage(err), 'error')
    },
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Clore la fiche ${incident.reference}`} description={`${incident.type_label} · ${incident.severity_label}`} className="max-w-lg">
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => mutation.mutate(v))}>
          <div>
            <Label htmlFor="inc-resolution">Mesure prise</Label>
            <Textarea
              id="inc-resolution"
              className="mt-1"
              placeholder="ex. Boîte remplacée, dossiers traités par désinsectisation"
              aria-invalid={!!formState.errors.resolution}
              aria-describedby="inc-resolution-err"
              {...register('resolution')}
            />
            <FieldError id="inc-resolution-err" message={formState.errors.resolution?.message} />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              Clore la fiche
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
