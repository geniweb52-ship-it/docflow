import {
  columnVisibilityFeature,
  rowSelectionFeature,
  rowSortingFeature,
  tableFeatures,
  useTable,
  type ColumnDef,
  type RowSelectionState,
  type SortingState,
  type ColumnVisibilityState as VisibilityState,
  type RowData,
} from '@tanstack/react-table'
import { ArrowDown, ArrowUp, ArrowUpDown, Columns3 } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import * as Popover from '@radix-ui/react-popover'
import { useTranslation } from 'react-i18next'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

/** Fonctionnalités communes à toutes les listes : tri et pagination côté serveur, sélection, colonnes masquables. */
export const dataTableFeatures = tableFeatures({ columnVisibilityFeature, rowSortingFeature, rowSelectionFeature })
export type DataColumn<T extends RowData> = ColumnDef<typeof dataTableFeatures, T, any> // eslint-disable-line @typescript-eslint/no-explicit-any

/** `sort` au format API : "reference" ou "-reference" (CDC §5.4). */
export function sortToState(sort: string): SortingState {
  if (!sort) return []
  return [{ id: sort.replace(/^-/, ''), desc: sort.startsWith('-') }]
}
export function stateToSort(s: SortingState): string {
  const first = s[0]
  return first ? `${first.desc ? '-' : ''}${first.id}` : ''
}

const VIS_PREFIX = 'docflow.columns.' // préférence d'affichage (autorisée en localStorage)

export interface DataTableProps<T extends RowData & { id: string }> {
  /** Identifiant stable, sert à mémoriser les colonnes masquées. */
  id: string
  columns: DataColumn<T>[]
  data: T[] | undefined
  isPending: boolean
  error: unknown
  onRetry?: () => void
  sort?: string
  onSortChange?: (sort: string) => void
  selectable?: boolean
  selection?: RowSelectionState
  onSelectionChange?: (s: RowSelectionState) => void
  emptyMessage?: ReactNode
  toolbar?: ReactNode
  dimmed?: boolean
  caption: string
}

const EMPTY: never[] = []

export function DataTable<T extends RowData & { id: string }>({
  id,
  columns,
  data,
  isPending,
  error,
  onRetry,
  sort = '',
  onSortChange,
  selectable = false,
  selection = {},
  onSelectionChange,
  emptyMessage,
  toolbar,
  dimmed,
  caption,
}: DataTableProps<T>) {
  const { t } = useTranslation()
  const [visibility, setVisibility] = useState<VisibilityState>(() => {
    try {
      return JSON.parse(localStorage.getItem(VIS_PREFIX + id) ?? '{}') as VisibilityState
    } catch {
      return {}
    }
  })

  const table = useTable({
    features: dataTableFeatures,
    columns,
    data: data ?? (EMPTY as T[]),
    getRowId: (row) => row.id,
    manualSorting: true,
    enableRowSelection: selectable,
    state: { sorting: sortToState(sort), rowSelection: selection, columnVisibility: visibility },
    onSortingChange: (updater) => {
      const next = typeof updater === 'function' ? updater(sortToState(sort)) : updater
      onSortChange?.(stateToSort(next))
    },
    onRowSelectionChange: (updater) => {
      const next = typeof updater === 'function' ? updater(selection) : updater
      onSelectionChange?.(next)
    },
    onColumnVisibilityChange: (updater) => {
      setVisibility((prev: VisibilityState) => {
        const next = typeof updater === 'function' ? updater(prev) : updater
        localStorage.setItem(VIS_PREFIX + id, JSON.stringify(next))
        return next
      })
    },
  })

  const hideable = table.getAllLeafColumns().filter((c) => c.getCanHide() && typeof c.columnDef.header === 'string')

  return (
    <div>
      <div className="flex flex-wrap items-center gap-2 px-5 pb-3 max-sm:px-4">
        <div className="flex flex-1 flex-wrap items-center gap-2 max-sm:grid max-sm:w-full max-sm:flex-none max-sm:grid-cols-2 max-sm:*:w-full max-sm:*:max-w-none max-sm:*:min-w-0 max-sm:*:first:col-span-2">{toolbar}</div>
        {hideable.length > 0 && (
          <Popover.Root>
            <Popover.Trigger asChild>
              <Button variant="outline" size="sm" aria-label={t('table.columnsLabel')}>
                <Columns3 /> {t('table.columns')}
              </Button>
            </Popover.Trigger>
            <Popover.Portal>
              <Popover.Content align="end" sideOffset={6} className="z-50 w-56 rounded-md border border-line bg-paper-surface p-2 shadow-overlay">
                {hideable.map((c) => (
                  <label key={c.id} className="flex items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-paper-hover">
                    <input type="checkbox" className="size-4 accent-brand" checked={c.getIsVisible()} onChange={() => c.toggleVisibility()} />
                    {c.columnDef.header as string}
                  </label>
                ))}
              </Popover.Content>
            </Popover.Portal>
          </Popover.Root>
        )}
      </div>

      {isPending ? (
        <Loading />
      ) : error ? (
        <ErrorState error={error} onRetry={onRetry} />
      ) : !data?.length ? (
        <EmptyState>{emptyMessage}</EmptyState>
      ) : (
        <div className={cn('overflow-x-auto transition-opacity', dimmed && 'opacity-60')}>
          {/* Sur téléphone, chaque ligne devient une carte : libellé de colonne à gauche, valeur à droite */}
          <table className="w-full border-collapse text-sm max-md:block">
            <caption className="sr-only">{caption}</caption>
            <thead className="max-md:hidden">
              {table.getHeaderGroups().map((group) => (
                <tr key={group.id}>
                  {selectable && (
                    <th scope="col" className="w-10 border-b border-line bg-paper-menu pl-5">
                      <input
                        type="checkbox"
                        aria-label={t('table.selectAll')}
                        className="size-4 accent-brand"
                        checked={table.getIsAllPageRowsSelected()}
                        onChange={() => table.toggleAllPageRowsSelected()}
                      />
                    </th>
                  )}
                  {group.headers.map((header) => {
                    const sorted = header.column.getIsSorted()
                    const canSort = header.column.getCanSort() && !!onSortChange
                    return (
                      <th
                        key={header.id}
                        scope="col"
                        aria-sort={sorted === 'asc' ? 'ascending' : sorted === 'desc' ? 'descending' : undefined}
                        className="border-b border-line bg-paper-menu px-5 py-2.5 text-left text-[11.5px] font-semibold tracking-[0.04em] whitespace-nowrap text-ink-3 uppercase"
                      >
                        {header.isPlaceholder ? null : canSort ? (
                          <button type="button" onClick={header.column.getToggleSortingHandler()} className="inline-flex items-center gap-1 tracking-[inherit] uppercase hover:text-ink">
                            <table.FlexRender header={header} />
                            {sorted === 'asc' ? <ArrowUp className="size-3" /> : sorted === 'desc' ? <ArrowDown className="size-3" /> : <ArrowUpDown className="size-3 opacity-40" />}
                          </button>
                        ) : (
                          <table.FlexRender header={header} />
                        )}
                      </th>
                    )
                  })}
                </tr>
              ))}
            </thead>
            <tbody className="max-md:block max-md:space-y-3 max-md:px-4 max-md:pb-4">
              {table.getRowModel().rows.map((row) => (
                <tr key={row.id} className={cn('hover:bg-paper-hover max-md:relative max-md:block max-md:rounded-lg max-md:border max-md:border-line max-md:px-4 max-md:py-3 max-md:shadow-card', row.getIsSelected() && 'bg-brand-soft/50')}>
                  {selectable && (
                    <td className="border-b border-line-soft pl-5 max-md:absolute max-md:top-3 max-md:right-4 max-md:border-0 max-md:p-0">
                      <input type="checkbox" aria-label={t('table.selectRow', { label: row.id })} className="size-4 accent-brand" checked={row.getIsSelected()} onChange={row.getToggleSelectedHandler()} />
                    </td>
                  )}
                  {row.getVisibleCells().map((cell, index) => (
                    <td
                      key={cell.id}
                      data-label={typeof cell.column.columnDef.header === 'string' ? cell.column.columnDef.header : ''}
                      className={cn(
                        'border-b border-line-soft px-5 py-3 align-middle',
                        'max-md:flex max-md:min-h-8 max-md:items-center max-md:justify-between max-md:gap-4 max-md:border-0 max-md:px-0 max-md:py-1 max-md:text-right max-md:before:shrink-0 max-md:before:text-left max-md:before:text-[13px] max-md:before:text-ink-3 max-md:before:content-[attr(data-label)]',
                        index === 0 && 'max-md:mb-1 max-md:justify-start max-md:pr-8 max-md:text-left max-md:font-medium max-md:before:hidden',
                      )}
                    >
                      <table.FlexRender cell={cell} />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
