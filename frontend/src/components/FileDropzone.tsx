import { Upload } from 'lucide-react'
import { useId, useRef, useState, type DragEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { formatBytes } from '@/lib/format'
import { cn } from '@/lib/utils'

export interface RejectedFile {
  name: string
  reason: string
}

/** Glisser-déposer multiple avec contrôle d'extension et de taille avant envoi (CDC §4.3). */
export function FileDropzone({
  allowedExtensions,
  maxSize,
  onFiles,
  multiple = true,
  disabled = false,
}: {
  allowedExtensions: string[]
  maxSize: number
  onFiles: (accepted: File[], rejected: RejectedFile[]) => void
  multiple?: boolean
  disabled?: boolean
}) {
  const { t } = useTranslation()
  const id = useId()
  const inputRef = useRef<HTMLInputElement>(null)
  const [over, setOver] = useState(false)

  function handle(list: FileList | null) {
    if (!list) return
    const accepted: File[] = []
    const rejected: RejectedFile[] = []
    for (const f of Array.from(list)) {
      const ext = f.name.includes('.') ? f.name.split('.').pop()!.toLowerCase() : ''
      if (!allowedExtensions.includes(ext)) rejected.push({ name: f.name, reason: t('dropzone.badFormat', { ext: ext || '?' }) })
      else if (f.size > maxSize) rejected.push({ name: f.name, reason: t('dropzone.tooBig', { max: formatBytes(maxSize) }) })
      else if (f.size === 0) rejected.push({ name: f.name, reason: t('dropzone.empty') })
      else accepted.push(f)
    }
    onFiles(accepted, rejected)
  }

  function onDrop(e: DragEvent) {
    e.preventDefault()
    setOver(false)
    if (!disabled) handle(e.dataTransfer.files)
  }

  return (
    <div
      onDragOver={(e) => (e.preventDefault(), setOver(true))}
      onDragLeave={() => setOver(false)}
      onDrop={onDrop}
      className={cn(
        'flex flex-col items-center gap-3 rounded-lg border-2 border-dashed px-6 py-10 text-center transition-colors',
        over ? 'border-brand bg-brand-soft' : 'border-line-strong bg-paper-surface',
        disabled && 'opacity-50',
      )}
    >
      <Upload className="size-6 text-ink-3" aria-hidden />
      <p className="font-medium">{t('dropzone.drop')}</p>
      <p className="text-sm text-ink-3">
        {t('dropzone.or')}{' '}
        <label htmlFor={id} className="cursor-pointer text-brand hover:underline">
          {t('dropzone.browse')}
        </label>
      </p>
      <p className="text-xs text-ink-3">
        {t('dropzone.constraints', { formats: allowedExtensions.map((e) => `.${e}`).join(', '), max: formatBytes(maxSize) })}
      </p>
      <input
        ref={inputRef}
        id={id}
        type="file"
        multiple={multiple}
        disabled={disabled}
        accept={allowedExtensions.map((e) => `.${e}`).join(',')}
        className="sr-only"
        onChange={(e) => {
          handle(e.target.files)
          if (inputRef.current) inputRef.current.value = ''
        }}
      />
    </div>
  )
}
