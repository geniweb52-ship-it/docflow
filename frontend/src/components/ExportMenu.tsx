import * as Popover from '@radix-ui/react-popover'
import { ChevronDown, Download, FileSpreadsheet, FileText } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'

export type ExportFormat = 'csv' | 'xlsx'

/** Bouton d'export qui propose le format : CSV (séparateur « ; ») ou classeur Excel (XLSX). */
export function ExportMenu({
  onExport,
  pending,
  label,
  size,
}: {
  onExport: (format: ExportFormat) => void
  pending: boolean
  label?: string
  size?: 'sm'
}) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const choose = (format: ExportFormat) => {
    setOpen(false)
    onExport(format)
  }
  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger asChild>
        <Button variant="outline" size={size} disabled={pending}>
          <Download /> {pending ? t('exportMenu.pending') : (label ?? t('exportMenu.label'))} <ChevronDown className="size-4" />
        </Button>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content align="end" sideOffset={6} className="z-50 w-56 rounded-lg border border-line bg-paper-surface p-1 shadow-overlay">
          <div aria-label={t('exportMenu.formats')} role="group">
            <button type="button" className="flex w-full items-center gap-2 rounded px-3 py-2 text-left text-sm hover:bg-paper" onClick={() => choose('xlsx')}>
              <FileSpreadsheet className="size-4 text-ink-3" /> {t('exportMenu.xlsx')}
            </button>
            <button type="button" className="flex w-full items-center gap-2 rounded px-3 py-2 text-left text-sm hover:bg-paper" onClick={() => choose('csv')}>
              <FileText className="size-4 text-ink-3" /> {t('exportMenu.csv')}
            </button>
          </div>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  )
}
