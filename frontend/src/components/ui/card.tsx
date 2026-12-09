import type { ComponentProps, ReactNode } from 'react'
import { cn } from '@/lib/utils'

export function Card({ className, ...props }: ComponentProps<'section'>) {
  return <section className={cn('rounded-lg border border-line bg-paper-surface shadow-card', className)} {...props} />
}

export function CardHeader({
  title,
  action,
  className,
  titleId,
}: {
  title: ReactNode
  action?: ReactNode
  className?: string
  titleId?: string
}) {
  return (
    <div className={cn('flex items-center justify-between gap-4 px-5 pt-4 pb-3', className)}>
      <h2 id={titleId} className="text-card font-semibold">
        {title}
      </h2>
      {action}
    </div>
  )
}
