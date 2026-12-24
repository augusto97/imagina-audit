import * as React from "react"
import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-[10px] text-sm font-medium transition-[background-color,border-color,box-shadow,color,transform] duration-150 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0 cursor-pointer",
  {
    variants: {
      variant: {
        default:
          "bg-[var(--accent-solid)] text-[var(--accent-on)] shadow-[inset_0_1px_0_rgb(255_255_255/0.22),0_1px_2px_rgb(15_23_42/0.16)] hover:bg-[var(--accent-solid-hover)] active:scale-[0.98]",
        destructive:
          "bg-red-700 text-white shadow-sm hover:bg-red-800 active:scale-[0.98]",
        outline:
          "border border-[var(--border-default)] bg-white text-[var(--text-primary)] shadow-[0_1px_2px_rgb(15_23_42/0.05)] hover:bg-[var(--bg-secondary)] hover:border-[var(--border-hover)]",
        secondary:
          "bg-[var(--bg-tertiary)] text-[var(--text-primary)] shadow-sm hover:bg-[var(--border-default)]",
        ghost:
          "hover:bg-[var(--bg-tertiary)] hover:text-[var(--text-primary)]",
        link: "text-[var(--accent-strong)] underline-offset-4 hover:underline",
        success:
          "bg-emerald-700 text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.2),0_1px_2px_rgb(15_23_42/0.16)] hover:bg-emerald-800 active:scale-[0.98]",
      },
      size: {
        default: "h-9 px-4 py-2 has-[>svg]:px-3",
        sm: "h-8 rounded-lg gap-1.5 px-3 has-[>svg]:px-2.5 text-xs",
        lg: "h-10 px-6 has-[>svg]:px-4",
        xl: "h-12 rounded-xl px-8 text-base",
        icon: "size-9",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"
  return (
    <Comp
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  )
}

export { Button, buttonVariants }
