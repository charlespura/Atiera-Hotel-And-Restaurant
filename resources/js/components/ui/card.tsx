import * as React from "react"

import { cn } from "@/lib/utils"

/*
 * shadcn's Card API, drawn as main's page section (hr-modules.css): <section class="hr-card"> with an
 * hr-card-title heading. main's card has its own padding, so the header and content add none.
 */
function Card({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card"
      className={cn("hr-card flex flex-col", className)}
      {...props}
    />
  )
}

function CardHeader({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-header"
      // A header laid out as a row (title left, buttons or search right) must not stay a centred column.
      className={cn("mb-[18px] flex flex-col gap-1.5", /\b(justify-between|flex-wrap)\b/.test(className ?? "") && "flex-row", className)}
      {...props}
    />
  )
}

function CardTitle({ className, style, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-title"
      className={cn("hr-card-title", className)}
      style={{ margin: 0, ...style }}
      {...props}
    />
  )
}

function CardDescription({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-description"
      className={cn("hr-muted", className)}
      {...props}
    />
  )
}

function CardContent({ className, ...props }: React.ComponentProps<"div">) {
  return <div data-slot="card-content" className={cn("min-w-0", className)} {...props} />
}

function CardFooter({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-footer"
      className={cn("hr-actions mt-[18px]", className)}
      {...props}
    />
  )
}

export { Card, CardHeader, CardFooter, CardTitle, CardDescription, CardContent }
