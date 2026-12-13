import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

/* shadcn's Badge API, drawn as main's hr-badge (hr-modules.css): default = info, destructive = danger, the rest neutral. */
const badgeVariants = cva("hr-badge gap-1 [&>svg]:size-3 [&>svg]:pointer-events-none", {
  variants: {
    variant: {
      default: "hr-badge-info",
      secondary: "hr-badge-neutral",
      destructive: "hr-badge-danger",
      outline: "hr-badge-neutral",
    },
  },
  defaultVariants: {
    variant: "default",
  },
})

function Badge({
  className,
  variant,
  asChild = false,
  ...props
}: React.ComponentProps<"span"> &
  VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot : "span"

  return (
    <Comp
      data-slot="badge"
      className={cn(badgeVariants({ variant }), className)}
      {...props}
    />
  )
}

export { Badge, badgeVariants }
