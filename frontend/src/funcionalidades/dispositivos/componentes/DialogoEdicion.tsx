import { useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Card, CardContent } from '@/componentes/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores, mensajeError } from '@/funcionalidades/seguridad/errores'
import { CamposPropios } from './CamposPropios'
import { useActualizarDispositivo, useDispositivo } from '../hooks'
import { marcaYModelo } from '../textos'
import type { DatosPropios, FichaDispositivo } from '../tipos'

const aFormulario = (d: FichaDispositivo): DatosPropios & { version: number } => ({
  version: d.version,
  nombre: d.nombre,
  codigo_patrimonial: d.codigo_patrimonial,
  numero_serie: d.numero_serie,
  direccion_mac: d.direccion_mac,
  nombre_stack: d.nombre_stack,
  fecha_adquisicion: d.fecha_adquisicion,
  proveedor: d.proveedor,
  garantia_hasta: d.garantia_hasta,
  atributos: Object.fromEntries(d.atributos.map((a) => [a.clave, a.valor])),
  capacidad_rack_u: d.capacidad_rack_u,
})

interface Props {
  dispositivo: FichaDispositivo
  abierto: boolean
  alCerrar: () => void
}

/** Edición de los datos propios en una ventana; la ubicación, el estado y el custodio cambian con su evento. */
export function DialogoEdicion({ dispositivo: d, abierto, alCerrar }: Props) {
  return (
    // Un clic fuera no la cierra: se perdería lo escrito.
    <Dialog open={abierto} onOpenChange={(a) => !a && alCerrar()} disablePointerDismissal>
      <DialogContent className="max-h-[90vh] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Editar {d.nombre}</DialogTitle>
          <DialogDescription>
            {d.codigo_interno} · {d.tipo.nombre} · {marcaYModelo(d.marca.nombre, d.modelo.nombre)}
          </DialogDescription>
        </DialogHeader>
        {/* Se monta al abrir: parte siempre de los datos guardados. */}
        <FormularioEdicion dispositivo={d} alCerrar={alCerrar} />
      </DialogContent>
    </Dialog>
  )
}

function FormularioEdicion({ dispositivo: data, alCerrar }: Omit<Props, 'abierto'>) {
  const { id } = data
  const { refetch } = useDispositivo(id)
  const guardado = useActualizarDispositivo()
  // Solo al abrir: recargar la ficha en segundo plano no pisa lo que se está escribiendo ni su versión.
  const [f, setF] = useState(() => aFormulario(data))
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const conflicto = isAxiosError(guardado.error) && guardado.error.response?.status === 409

  const cambiar = (cambio: Partial<DatosPropios>) => setF((d) => ({ ...d, ...cambio }))

  function guardar(evento: FormEvent) {
    evento.preventDefault()
    guardado.mutate(
      { id, datos: f },
      {
        onSuccess: (d) => {
          toast.success(`«${d.nombre}» guardado.`)
          alCerrar()
        },
        // El campo con error puede quedar fuera de la vista.
        onError: (e) => toast.error(mensajeError(e)),
      },
    )
  }

  async function cargarActual() {
    const { data: actual, isSuccess } = await refetch()
    if (!isSuccess) return
    setF(aFormulario(actual))
    guardado.reset()
  }

  return (
    <>
      <form id="form-edicion" onSubmit={guardar} className="-mx-4 grid auto-rows-max content-start gap-4 overflow-y-auto px-4 py-1" noValidate>
        <Card>
          <CardContent>
            <CampoFormulario
              id="nombre"
              etiqueta="Nombre"
              maxLength={80}
              value={f.nombre}
              error={errores?.campos.nombre}
              onChange={(e) => cambiar({ nombre: e.target.value })}
            />
          </CardContent>
        </Card>
        <CamposPropios f={f} alCambiar={cambiar} tipo={data.tipo} atributos={data.atributos} errores={errores?.campos ?? {}} />
      </form>
      {/* Con los botones: el aviso de conflicto se ve sin bajar hasta el final. */}
      <DialogFooter className="sm:items-center">
        {(errores?.general ?? errores?.campos.dispositivo) && (
          <p className="text-sm text-destructive sm:mr-auto">{errores.general ?? errores.campos.dispositivo}</p>
        )}
        {conflicto && (
          <Button type="button" variant="outline" onClick={cargarActual}>
            Cargar la versión actual
          </Button>
        )}
        <Button type="button" variant="outline" onClick={alCerrar}>
          Cancelar
        </Button>
        <Button type="submit" form="form-edicion" disabled={guardado.isPending}>
          Guardar
        </Button>
      </DialogFooter>
    </>
  )
}
