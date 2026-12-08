import type { ComponentProps } from 'react'
import { cn } from '@/lib/utils'

export function Input({ className, ...props }: ComponentProps<'input'>) {
  return (
    <input
      className={cn(
        'h-11 w-full rounded-md border border-line-strong bg-paper-surface px-3 text-sm text-ink placeholder:text-ink-3',
        'field-focus aria-[invalid=true]:border-danger disabled:bg-paper disabled:text-ink-3',
        className,
      )}
      {...props}
    />
  )
}

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
  return (
    <textarea
      rows={3}
      className={cn('w-full rounded-md border border-line-strong bg-paper-surface p-2 text-sm text-ink field-focus aria-[invalid=true]:border-danger', className)}
      {...props}
    />
  )
}

export function Select({ className, ...props }: ComponentProps<'select'>) {
  return (
    <select
      className={cn(
        'h-11 rounded-md border border-line-strong bg-paper-surface px-3 text-sm text-ink',
        'field-focus aria-[invalid=true]:border-danger',
        className,
      )}
      {...props}
    />
  )
}

export function Label({ className, ...props }: ComponentProps<'label'>) {
  return <label className={cn('text-[13px] font-medium text-ink-2', className)} {...props} />
}

export function FieldError({ id, message }: { id: string; message?: string }) {
  if (!message) return null
  return (
    <p id={id} role="alert" className="mt-1 text-sm text-danger">
      {message}
    </p>
  )
}
