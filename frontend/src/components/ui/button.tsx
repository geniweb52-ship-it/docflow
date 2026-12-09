import { Slot } from '@radix-ui/react-slot'
import { cva, type VariantProps } from 'class-variance-authority'
import type { ComponentProps } from 'react'
import { cn } from '@/lib/utils'

const buttonVariants = cva(
  'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-colors disabled:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
  {
    variants: {
      variant: {
        primary: 'bg-brand text-white shadow-button hover:bg-brand-dark disabled:opacity-50',
        outline: 'border border-line-strong bg-paper-surface text-ink shadow-button hover:bg-paper-hover disabled:opacity-50',
        ghost: 'text-ink-2 hover:bg-paper-hover disabled:opacity-50',
        link: 'text-brand hover:text-brand-dark hover:underline px-0 h-auto underline-offset-2',
        danger: 'bg-danger text-white shadow-button hover:bg-danger/90 disabled:opacity-50',
      },
      size: {
        sm: 'h-8 px-3 max-sm:h-11',
        md: 'h-10 px-4 max-sm:h-11',
        lg: 'h-12 px-5 text-base',
        icon: 'size-8 max-sm:size-11',
      },
    },
    defaultVariants: { variant: 'primary', size: 'md' },
  },
)

export interface ButtonProps extends ComponentProps<'button'>, VariantProps<typeof buttonVariants> {
  asChild?: boolean
}

/** Un bouton n'envoie pas de formulaire sauf si on le demande (type="submit"). */
const DEFAULT_TYPE = 'button' as const

export function Button({ className, variant, size, asChild, type, ...props }: ButtonProps) {
  const Comp = asChild ? Slot : 'button'
  return (
    <Comp
      className={cn(buttonVariants({ variant, size }), className)}
      {...(asChild ? {} : { type: type ?? DEFAULT_TYPE })}
      {...props}
    />
  )
}
