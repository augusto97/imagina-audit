import * as React from "react"
import { cn } from "@/lib/utils"

function Card({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card"
      className={cn(
        "bg-white text-[var(--text-primary)] flex flex-col gap-4 rounded-2xl border border-[var(--border-card)] py-5 shadow-[var(--shadow-card)] has-[>[data-own-padding]:only-child]:py-0",
        className
      )}
      {...props}
    />
  )
}

function CardHeader({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-header"
      className={cn(
        "flex flex-col gap-1.5 px-6 [.border-b]:pb-6",
        className
      )}
      {...props}
    />
  )
}

function CardTitle({ className, ...props }: React.ComponentProps<"h2">) {
  return (
    <h2
      data-slot="card-title"
      className={cn("leading-none font-semibold", className)}
      {...props}
    />
  )
}

function CardDescription({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-description"
      className={cn("text-sm text-[var(--text-secondary)]", className)}
      {...props}
    />
  )
}

function CardContent({ className, ...props }: React.ComponentProps<"div">) {
  // Si el contenido trae su propio relleno vertical, la tarjeta no suma el suyo.
  const own = /(^|\s)(p|py|pt|pb)-/.test(className ?? "")
  const onlyTop = own && !/(^|\s)(p|py|pb)-/.test(className ?? "")
  const onlyBottom = own && !/(^|\s)(p|py|pt)-/.test(className ?? "")
  return (
    <div
      data-slot="card-content"
      data-own-padding={own || undefined}
      className={cn("px-6", onlyTop && "only:pb-6", onlyBottom && "only:pt-6", className)}
      {...props}
    />
  )
}

function CardFooter({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-footer"
      className={cn("flex items-center px-6 [.border-t]:pt-6", className)}
      {...props}
    />
  )
}

export { Card, CardHeader, CardFooter, CardTitle, CardDescription, CardContent }
