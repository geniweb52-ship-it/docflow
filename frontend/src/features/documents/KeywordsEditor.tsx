import { Pencil } from 'lucide-react'
import { useState } from 'react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input, Label } from '@/components/ui/input'
import { useCan } from '@/features/auth/api'
import { splitKeywords } from './keywords'

/** Mots-clés libres d'un document (GED-001) : affichés en étiquettes, modifiables par qui peut créer des documents. */
export function KeywordsEditor({
  keywords,
  locked,
  pending,
  onSave,
}: {
  keywords: string[]
  locked: boolean
  pending: boolean
  onSave: (keywords: string[], done: () => void) => void
}) {
  const canEdit = useCan('document.create') && !locked
  const [editing, setEditing] = useState(false)
  const [value, setValue] = useState('')

  if (editing) {
    return (
      <form
        className="space-y-2"
        onSubmit={(e) => {
          e.preventDefault()
          onSave(splitKeywords(value), () => setEditing(false))
        }}
      >
        <Label htmlFor="doc-keywords">Mots-clés (séparés par des virgules, 20 au plus)</Label>
        <Input id="doc-keywords" className="h-11" maxLength={600} value={value} onChange={(e) => setValue(e.target.value)} autoFocus />
        <div className="flex justify-end gap-2">
          <Button variant="outline" size="sm" onClick={() => setEditing(false)}>
            Annuler
          </Button>
          <Button type="submit" size="sm" disabled={pending}>
            Enregistrer
          </Button>
        </div>
      </form>
    )
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      <span className="text-xs text-ink-3">Mots-clés :</span>
      {keywords.length === 0 ? <span className="text-sm text-ink-3">aucun</span> : keywords.map((k) => <Badge key={k}>{k}</Badge>)}
      {canEdit && (
        <Button
          variant="ghost"
          size="sm"
          aria-label="Modifier les mots-clés"
          onClick={() => {
            setValue(keywords.join(', '))
            setEditing(true)
          }}
        >
          <Pencil className="size-4" /> Modifier
        </Button>
      )}
    </div>
  )
}
