import type { ComponentProps } from 'react'
import { CampoPassword } from '@/componentes/comunes/CampoPassword'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'

interface Props extends ComponentProps<'input'> {
  id: string
  etiqueta: string
  error?: string
}

export function CampoFormulario({ id, etiqueta, error, type, ...props }: Props) {
  const campo = { id, name: id, 'aria-invalid': !!error, 'aria-describedby': error ? `${id}-error` : undefined, ...props }

  return (
    <div className="grid gap-2">
      <Label htmlFor={id}>{etiqueta}</Label>
      {type === 'password' ? <CampoPassword {...campo} /> : <Input type={type} {...campo} />}
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  )
}
