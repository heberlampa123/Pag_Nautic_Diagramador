import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { useEffect, useState } from 'react'
import { Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { useTiposCable } from '@/funcionalidades/catalogo/hooks'
import { leerErrores, mensajeError } from '@/funcionalidades/seguridad/errores'
import { useActualizarEnlaceLogico, useEliminarEnlaceLogico, useEnlaceLogico } from '../hooks'
import { COLOR_MEDIO } from './ElementosDiagrama'

/** Características de un enlace lógico: extremos y cable; cambiar cable o descripción, o eliminarlo. */
export function PanelEnlaceLogico({ id, editable, alCerrar }: { id: number; editable: boolean; alCerrar: () => void }) {
  const { data: enlace, isPending } = useEnlaceLogico(id)
  const cables = useTiposCable()
  const actualizar = useActualizarEnlaceLogico()
  const eliminar = useEliminarEnlaceLogico()
  const [cable, setCable] = useState<number | null>(null)
  const [descripcion, setDescripcion] = useState('')
  const errores = actualizar.error ? leerErrores(actualizar.error) : null

  useEffect(() => {
    if (!enlace) return
    setCable(enlace.tipo_cable.id)
    setDescripcion(enlace.descripcion ?? '')
  }, [enlace])

  if (isPending) return <p className="text-sm text-muted-foreground">Cargando…</p>
  if (!enlace) return null
  const cambiado = cable !== enlace.tipo_cable.id || descripcion.trim() !== (enlace.descripcion ?? '')

  return (
    <div className="grid gap-3 text-sm">
      <div className="flex items-start justify-between gap-2">
        <div>
          <p className="text-xs font-medium text-muted-foreground uppercase">Enlace lógico</p>
          <p className="flex items-center gap-2 font-medium">
            <span className="inline-block h-1 w-5 rounded" style={{ background: COLOR_MEDIO[enlace.tipo_cable.medio] ?? '#64748b' }} />
            {enlace.tipo_cable.nombre}
          </p>
        </div>
        <Button size="icon-sm" variant="ghost" aria-label="Cerrar" onClick={alCerrar}>
          <X />
        </Button>
      </div>
      <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
        <dt className="text-muted-foreground">Origen</dt>
        <dd>
          {enlace.a.dispositivo} · <b>{enlace.a.puerto}</b>
        </dd>
        <dt className="text-muted-foreground">Destino</dt>
        <dd>
          {enlace.b.dispositivo} · <b>{enlace.b.puerto}</b>
        </dd>
      </dl>
      {editable && (
        <>
          <CampoSeleccion
            id="cable-enlace"
            etiqueta="Tipo de cable"
            items={(cables.data ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))}
            valor={cable ? String(cable) : null}
            alCambiar={(v) => setCable(Number(v))}
            error={errores?.campos.tipo_cable_id}
          />
          <div className="grid gap-2">
            <Label htmlFor="descripcion-enlace">Descripción</Label>
            <Textarea id="descripcion-enlace" value={descripcion} maxLength={255} onChange={(e) => setDescripcion(e.target.value)} />
          </div>
          {errores?.general && <p className="text-xs text-destructive">{errores.general}</p>}
          <div className="flex flex-wrap gap-2">
            <Button
              size="sm"
              disabled={!cambiado || !cable || actualizar.isPending}
              onClick={() =>
                actualizar.mutate(
                  { id: enlace.id, tipo_cable_id: cable!, descripcion: descripcion.trim() || null },
                  { onSuccess: () => toast.success('Enlace actualizado.') },
                )
              }
            >
              Guardar
            </Button>
            <Confirmacion
              disparador={<Button size="sm" variant="outline" disabled={eliminar.isPending} />}
              titulo="Eliminar enlace lógico"
              descripcion="Los puertos quedan libres."
              confirmar="Eliminar"
              peligroso
              alConfirmar={() =>
                eliminar.mutate(enlace.id, {
                  onSuccess: () => {
                    toast.success('Enlace eliminado.')
                    alCerrar()
                  },
                  onError: (e) => toast.error(mensajeError(e)),
                })
              }
            >
              <Trash2 /> Eliminar
            </Confirmacion>
          </div>
        </>
      )}
    </div>
  )
}
