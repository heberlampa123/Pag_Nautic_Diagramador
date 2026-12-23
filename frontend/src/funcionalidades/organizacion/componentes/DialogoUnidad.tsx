import { useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDetalle } from '@/hooks/useDetalle'
import { useArbolUnidades, useGuardarUnidad } from '../hooks'
import type { UnidadEnArbol } from '../tipos'

const NINGUNA = '0'

export type ModoUnidad = { modo: 'registrar' } | { modo: 'editar' | 'dependencia'; unidad: UnidadEnArbol }

const TITULOS = { registrar: 'Registrar unidad', editar: 'Editar unidad', dependencia: 'Cambiar de quién depende' }

interface Props {
  /** Nulo: cerrado. */
  abierto: ModoUnidad | null
  alCerrar: () => void
}

export function DialogoUnidad({ abierto, alCerrar }: Props) {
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

function Formulario({ alCerrar, ...props }: ModoUnidad & Pick<Props, 'alCerrar'>) {
  const { modo } = props
  const unidad = props.modo === 'registrar' ? null : props.unidad
  const { abrir } = useDetalle()
  const { arbol = [] } = useArbolUnidades('todos')
  const [f, setF] = useState({ nombre: unidad?.nombre ?? '', codigo: unidad?.codigo ?? '', padre: String(unidad?.padre_id ?? NINGUNA) })
  const guardar = useGuardarUnidad()
  const errores = guardar.error ? leerErrores(guardar.error) : null

  // No puede depender de sí misma ni de las que dependen de ella (están debajo en el árbol).
  const excluidas = new Set<number>()
  if (unidad) {
    const inicio = arbol.findIndex((u) => u.id === unidad.id)
    for (let i = inicio; i >= 0 && i < arbol.length && (i === inicio || arbol[i].profundidad > arbol[inicio].profundidad); i++) {
      excluidas.add(arbol[i].id)
    }
  }
  const opciones = [
    { value: NINGUNA, label: 'Ninguna (unidad principal)' },
    // La actual se muestra aunque esté inactiva.
    ...arbol.filter((u) => (u.activo || u.id === unidad?.padre_id) && !excluidas.has(u.id)).map((u) => ({ value: String(u.id), label: u.ruta })),
  ]

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    guardar.mutate(
      { id: unidad?.id, datos: { nombre: f.nombre, codigo: f.codigo || null, padre_id: f.padre === NINGUNA ? null : Number(f.padre) } },
      {
        onSuccess: (u) => {
          if (unidad) toast.success(`«${u.nombre}» guardada.`)
          else toast.success(`«${u.nombre}» registrada.`, { action: { label: 'Ver detalles', onClick: () => abrir('unidad', u.id) } })
          alCerrar()
        },
      },
    )
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>{TITULOS[modo]}</DialogTitle>
        <DialogDescription>{unidad ? unidad.ruta : 'Carrera, dirección o unidad de la universidad.'}</DialogDescription>
      </DialogHeader>
      <form id="form-unidad" onSubmit={enviar} className="grid gap-3" noValidate>
        {modo !== 'dependencia' && (
          <>
            <CampoFormulario
              id="nombre"
              etiqueta="Nombre"
              autoFocus
              value={f.nombre}
              error={errores?.campos.nombre}
              onChange={(e) => setF((d) => ({ ...d, nombre: e.target.value }))}
            />
            <CampoFormulario
              id="codigo"
              etiqueta="Código (opcional)"
              value={f.codigo}
              error={errores?.campos.codigo}
              onChange={(e) => setF((d) => ({ ...d, codigo: e.target.value }))}
            />
          </>
        )}
        {modo !== 'editar' && (
          <CampoSeleccion
            id="padre"
            etiqueta="Depende de"
            items={opciones}
            valor={f.padre}
            alCambiar={(padre) => setF((d) => ({ ...d, padre }))}
            // Al mover, el nombre puede repetirse en la unidad elegida.
            error={errores?.campos.padre_id ?? (modo === 'dependencia' ? errores?.campos.nombre : undefined)}
          />
        )}
        {errores?.general && <p className="text-sm text-destructive">{errores.general}</p>}
      </form>
      <DialogFooter>
        <Button type="button" variant="outline" onClick={alCerrar}>
          Cancelar
        </Button>
        <Button type="submit" form="form-unidad" disabled={guardar.isPending}>
          {unidad ? 'Guardar' : 'Registrar'}
        </Button>
      </DialogFooter>
    </>
  )
}
