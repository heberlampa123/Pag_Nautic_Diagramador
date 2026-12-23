import type { ReactNode } from 'react'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'

interface Props {
  titulo: string
  descripcion: string
  abierto: boolean
  alCerrar: () => void
  alEnviar: () => void
  motivo: string
  alCambiarMotivo: (motivo: string) => void
  errores: Record<string, string>
  general?: string | null
  guardando: boolean
  peligroso?: boolean
  ancho?: boolean
  children: ReactNode
}

/** Diálogo de un cambio del ciclo de vida: sus campos y el motivo, que siempre se exige (RN-10). */
export function DialogoCambio(p: Props) {
  return (
    <DialogoFormulario abierto={p.abierto} alCerrar={p.alCerrar} ancha={p.ancho}>
      <Formulario
        id="form-cambio"
        titulo={p.titulo}
        descripcion={p.descripcion}
        enviar="Guardar"
        deshabilitado={p.guardando}
        peligroso={p.peligroso}
        error={p.general ?? p.errores.dispositivo}
        alEnviar={p.alEnviar}
        alCerrar={p.alCerrar}
      >
        {p.children}
        <div className="grid gap-2">
          <Label htmlFor="motivo-cambio">Motivo</Label>
          <Textarea
            id="motivo-cambio"
            value={p.motivo}
            maxLength={500}
            aria-invalid={!!p.errores.motivo}
            onChange={(e) => p.alCambiarMotivo(e.target.value)}
          />
          {p.errores.motivo && <p className="text-sm text-destructive">{p.errores.motivo}</p>}
        </div>
      </Formulario>
    </DialogoFormulario>
  )
}
