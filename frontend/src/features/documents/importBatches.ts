import { uploadFile } from '@/lib/api/files'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { ImportBatchItem } from '@/lib/api/types'

/**
 * Fichiers choisis sur la page de dépôt, remis à la page du lot qui vient d'être créé.
 * Ils restent en mémoire : après un rechargement, la reprise se fait en redéposant les fichiers.
 */
const handOff = new Map<string, File[]>()

export function handOffFiles(batchId: string, files: File[]) {
  handOff.set(batchId, files)
}

export function takeHandedOffFiles(batchId: string): File[] {
  const files = handOff.get(batchId) ?? []
  handOff.delete(batchId)
  return files
}

export const isDone = (i: ImportBatchItem) => i.status === 'importe' || i.status === 'doublon'

/**
 * Associe des fichiers aux éléments du lot par nom et taille, comme le serveur.
 * Seuls les éléments encore à envoyer (en attente ou en erreur) sont retenus.
 */
export function matchFiles(items: ImportBatchItem[], files: File[]): { pairs: [ImportBatchItem, File][]; unmatched: File[]; alreadyDone: File[] } {
  const pairs: [ImportBatchItem, File][] = []
  const unmatched: File[] = []
  const alreadyDone: File[] = []
  const used = new Set<string>()
  for (const file of files) {
    const item = items.find((i) => i.file_name === file.name && i.size === file.size && !used.has(i.id))
    if (!item) unmatched.push(file)
    else if (isDone(item)) alreadyDone.push(file)
    else {
      used.add(item.id)
      pairs.push([item, file])
    }
  }
  return { pairs, unmatched, alreadyDone }
}

export interface ItemProgress {
  progress: number
  error?: string
}

/** Envoie les fichiers d'un lot, deux à la fois ; chaque résultat est remonté dès réception. */
export async function sendBatchFiles(
  batchId: string,
  pairs: [ImportBatchItem, File][],
  chunkSize: number,
  on: { progress: (itemId: string, p: ItemProgress | null) => void; done: (item: ImportBatchItem) => void },
): Promise<void> {
  const queue = [...pairs]
  const worker = async () => {
    for (let next = queue.shift(); next; next = queue.shift()) {
      const [item, file] = next
      on.progress(item.id, { progress: 0 })
      const handle = uploadFile<{ data: ImportBatchItem }>(`/import-batches/${batchId}/items/${item.id}`, file, {}, { chunkSize, onProgress: (p) => on.progress(item.id, { progress: p }) })
      try {
        const r = await handle.promise
        on.progress(item.id, null)
        on.done(r.data)
      } catch (err) {
        const fieldError = isApiError(err) ? Object.values(err.fieldErrors)[0]?.[0] : undefined
        on.progress(item.id, { progress: 0, error: fieldError ?? errorMessage(err) })
      }
    }
  }
  await Promise.all([worker(), worker()])
}
