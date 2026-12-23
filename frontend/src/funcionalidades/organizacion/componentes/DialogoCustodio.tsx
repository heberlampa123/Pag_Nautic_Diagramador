import { useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDetalle } from '@/hooks/useDetalle'
import { useArbolUnidades, useGuardarCustodio } from '../hooks'
import type { Custodio } from '../tipos'

export type ModoCustodio = { modo: 'registrar'; unidadId: number | null } | { modo: 'editar' | 'unidad'; custodio: Custodio }

const TITULOS = { registrar: 'Registrar custodio', editar: 'Editar custodio', unidad: 'Cambiar unidad' }

interface Props {
  /** Nulo: cerrado. */
  abierto: ModoCustodio | null
  alCerrar: () => void
}

export function DialogoCustodio({ abierto, alCerrar }: Props) {
  return (
    // Un clic fuera no la cierra: se perdería lo escrito.
    <Dialog open={!!abierto} onOpenChange={(a) => !a && alCerrar()} disablePointerDismissal>
      <DialogContent>
        {/* Se monta al abrir: parte siempre de los datos guardados. */}
        {abierto && <Formulario {...abierto} alCerrar={alCerrar} />}
      </DialogContent>
    </Dialog>
  )
}

function Formulario({ alCerrar, ...props }: ModoCustodio & Pick<Props, 'alCerrar'>) {
  const { modo } = props
  const custodio = props.modo === 'registrar' ? null : props.custodio
  const unidadId = props.modo === 'registrar' ? props.unidadId : props.custodio.unidad.id
  const { abrir } = useDetalle()
  const { arbol = [] } = useArbolUnidades('todos')
  const [f, setF] = useState({
    nombre: custodio?.nombre_completo ?? '',
    cargo: custodio?.cargo ?? '',
    unidad: unidadId ? String(unidadId) : null,
  })
  const guardar = useGuardarCustodio()
  const errores = guardar.error ? leerErrores(guardar.error) : null

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    guardar.mutate(
      { id: custodio?.id, datos: { nombre_completo: f.nombre, cargo: f.cargo || null, unidad_organizacional_id: Number(f.unidad) } },
      {
        onSuccess: (c) => {
          if (custodio) toast.success(`«${c.nombre_completo}» guardado.`)
          else toast.success(`«${c.nombre_completo}» registrado.`, { action: { label: 'Ver detalles', onClick: () => abrir('custodio', c.id) } })
          alCerrar()
        },
      },
    )
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>{TITULOS[modo]}</DialogTitle>
        <DialogDescription>{custodio ? custodio.nombre_completo : 'Funcionario a cargo de dispositivos.'}</DialogDescription>
      </DialogHeader>
      <form id="form-custodio" onSubmit={enviar} className="grid gap-3" noValidate>
        {modo !== 'unidad' && (
          <>
            <CampoFormulario
              id="nombre_completo"
              etiqueta="Nombre completo"
              autoFocus
              value={f.nombre}
              error={errores?.campos.nombre_completo}
              onChange={(e) => setF((d) => ({ ...d, nombre: e.target.value }))}
            />
            <CampoFormulario
              id="cargo"
              etiqueta="Cargo (opcional)"
              value={f.cargo}
              error={errores?.campos.cargo}
              onChange={(e) => setF((d) => ({ ...d, cargo: e.target.value }))}
            />
          </>
        )}
        {modo !== 'editar' && (
          <CampoSeleccion
            id="unidad-custodio"
            etiqueta="Unidad"
            // La actual se muestra aunque esté inactiva.
            items={arbol.filter((u) => u.activo || u.id === unidadId).map((u) => ({ value: String(u.id), label: u.ruta }))}
            valor={f.unidad}
            alCambiar={(unidad) => setF((d) => ({ ...d, unidad }))}
            error={errores?.campos.unidad_organizacional_id}
          />
        )}
        {errores?.general && <p className="text-sm text-destructive">{errores.general}</p>}
      </form>
      <DialogFooter>
        <Button type="button" variant="outline" onClick={alCerrar}>
          Cancelar
        </Button>
        <Button type="submit" form="form-custodio" disabled={guardar.isPending || !f.unidad}>
          {custodio ? 'Guardar' : 'Registrar'}
        </Button>
      </DialogFooter>
    </>
  )
}
