import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

/*
 * shadcn's Button API, drawn as main's buttons (components.css): default = ui-button-primary, outline and
 * secondary = ui-button-secondary, destructive = ui-button-danger, ghost = a plain ui-button, link = hr-link,
 * size "icon" = ui-icon-button. main's buttons have one size, so "sm" and "lg" change nothing.
 */
const buttonVariants = cva(
  "disabled:pointer-events-none [&_svg]:pointer-events-none [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default: "ui-button ui-button-primary",
        destructive: "ui-button ui-button-danger",
        outline: "ui-button ui-button-secondary",
        secondary: "ui-button ui-button-secondary",
        ghost: "ui-button",
        link: "hr-link inline-flex items-center gap-1",
      },
      size: {
        default: "",
        sm: "",
        lg: "",
        icon: "ui-icon-button",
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
  const classes =
    size === "icon" && variant !== "destructive"
      ? cn("ui-icon-button", className)
      : cn(buttonVariants({ variant, size }), className)

  return <Comp data-slot="button" className={classes} {...props} />
}

export { Button, buttonVariants }
