import type { ComponentProps } from 'react'
import { cn } from '@/lib/utils'

export function Table({ className, ...props }: ComponentProps<'table'>) {
  return (
    <div className="overflow-x-auto">
      <table className={cn('w-full border-collapse text-sm', className)} {...props} />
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
