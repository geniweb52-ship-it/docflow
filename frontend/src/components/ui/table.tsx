import { useLayoutEffect, useRef, type ComponentProps } from 'react'
import { cn } from '@/lib/utils'

/**
 * Tableau simple. Sur téléphone (< 768 px), chaque ligne devient une carte : la première cellule sert de titre,
 * les suivantes s'affichent « libellé de colonne : valeur ». Les libellés sont recopiés des en-têtes
 * (`data-label`) après chaque rendu. `stack={false}` garde le tableau défilant horizontalement.
 */
export function Table({ className, stack = true, ...props }: ComponentProps<'table'> & { stack?: boolean }) {
  const ref = useRef<HTMLTableElement>(null)
  useLayoutEffect(() => {
    const table = ref.current
    if (!stack || !table) return
    const labels = Array.from(table.querySelectorAll('thead th')).map((th) => th.textContent?.trim() ?? '')
    table.querySelectorAll('tbody tr').forEach((tr) => {
      Array.from(tr.children).forEach((cell, i) => {
        if (cell.getAttribute('data-label') !== (labels[i] ?? '')) cell.setAttribute('data-label', labels[i] ?? '')
      })
    })
  })
  return (
    <div className="overflow-x-auto">
      <table
        ref={ref}
        className={cn(
          'w-full border-collapse text-sm',
          stack && [
            'max-md:block max-md:[&_caption]:sr-only max-md:[&_thead]:hidden max-md:[&_tbody]:block max-md:[&_tbody]:space-y-3 max-md:[&_tbody]:p-4',
            'max-md:[&_tbody_tr]:block max-md:[&_tbody_tr]:rounded-lg max-md:[&_tbody_tr]:border max-md:[&_tbody_tr]:border-line max-md:[&_tbody_tr]:bg-paper-surface max-md:[&_tbody_tr]:px-4 max-md:[&_tbody_tr]:py-3',
            'max-md:[&_tbody_td]:flex max-md:[&_tbody_td]:min-h-8 max-md:[&_tbody_td]:items-center max-md:[&_tbody_td]:justify-between max-md:[&_tbody_td]:gap-4 max-md:[&_tbody_td]:border-0 max-md:[&_tbody_td]:px-0 max-md:[&_tbody_td]:py-1 max-md:[&_tbody_td]:text-right',
            'max-md:[&_tbody_td]:before:shrink-0 max-md:[&_tbody_td]:before:text-left max-md:[&_tbody_td]:before:text-[13px] max-md:[&_tbody_td]:before:font-normal max-md:[&_tbody_td]:before:text-ink-3 max-md:[&_tbody_td]:before:content-[attr(data-label)]',
            'max-md:[&_tbody_td:first-child]:justify-start max-md:[&_tbody_td:first-child]:text-left max-md:[&_tbody_td:first-child]:font-medium max-md:[&_tbody_td:first-child]:before:hidden',
            'max-md:[&_tbody_td[colspan]]:justify-center max-md:[&_tbody_td[colspan]]:before:hidden',
          ],
          className,
        )}
        {...props}
      />
    </div>
  )
}
export function Th({ className, ...props }: ComponentProps<'th'>) {
  return (
    <th
      scope="col"
      className={cn('border-b border-line bg-paper-menu px-5 py-2.5 text-left text-[11.5px] font-semibold tracking-[0.04em] whitespace-nowrap text-ink-3 uppercase', className)}
      {...props}
    />
  )
}
export function Td({ className, ...props }: ComponentProps<'td'>) {
  return <td className={cn('border-b border-line-soft px-5 py-3 align-middle tabular-nums', className)} {...props} />
}
