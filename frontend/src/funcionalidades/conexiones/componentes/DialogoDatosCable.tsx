import { useEffect, useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { useTiposCable } from '@/funcionalidades/catalogo/hooks'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores, mensajeError } from '@/funcionalidades/seguridad/errores'
import { etiquetaPropuesta } from '../api'
import { useCompletar } from '../hooks'
import { TRAMOS, textoPuerto, type Conexion, type Tramo } from '../tipos'

interface Props {
  conexion: Conexion | null
  alCerrar: () => void
}

/** Categoría, tramo, etiqueta, longitud y si es cruzado (CU-09, paso 7). */
export function DialogoDatosCable({ conexion, alCerrar }: Props) {
  const cables = useTiposCable()
  const [categoria, setCategoria] = useState<number | null>(null)
  const [tramo, setTramo] = useState<Tramo | null>(null)
  const [etiqueta, setEtiqueta] = useState('')
  const [longitud, setLongitud] = useState('')
  const [cruzado, setCruzado] = useState(false)
  const guardado = useCompletar()
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const categorias = cables.data?.find((c) => c.id === conexion?.cable.tipo_id)?.categorias ?? []

  useEffect(() => {
    if (!conexion) return
    setCategoria(conexion.cable.categoria_id)
    setTramo(conexion.tramo)
    setEtiqueta(conexion.etiqueta ?? '')
    setLongitud(conexion.longitud_m === null ? '' : String(conexion.longitud_m))
    setCruzado(conexion.es_cruzado)
    guardado.reset()
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [conexion])

  async function proponer() {
    try {
      setEtiqueta((await etiquetaPropuesta(conexion!.id)).etiqueta)
    } catch (e) {
      toast.error(mensajeError(e))
    }
  }

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    guardado.mutate(
      {
        id: conexion!.id,
        datos: {
          categoria_cable_id: categoria,
          tramo,
          etiqueta: etiqueta.trim() || null,
          longitud_m: longitud.trim() ? Number(longitud.replace(',', '.')) : null,
          es_cruzado: cruzado,
        },
      },
      {
        onSuccess: () => {
          toast.success('Datos del cable guardados.')
          alCerrar()
        },
      },
    )
  }

  return (
    <Dialog open={!!conexion} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Datos del cable {conexion?.cable.tipo}</DialogTitle>
          <DialogDescription>
            {conexion &&
              `${conexion.propio.dispositivo.nombre} ${textoPuerto(conexion.propio)} ↔ ${conexion.otro.dispositivo.nombre} ${textoPuerto(conexion.otro)}`}
          </DialogDescription>
        </DialogHeader>
        <form id="form-cable" onSubmit={enviar} className="grid gap-3" noValidate>
          <div className="grid gap-3 sm:grid-cols-2">
            {categorias.length > 0 && (
              <CampoSeleccion
                id="categoria"
                etiqueta="Categoría"
                items={categorias.map((c) => ({ value: String(c.id), label: c.nombre }))}
                valor={categoria ? String(categoria) : null}
                alCambiar={(v) => setCategoria(Number(v))}
                error={errores?.campos.categoria_cable_id}
              />
            )}
            <CampoSeleccion
              id="tramo-cable"
              etiqueta="Tramo"
              items={Object.entries(TRAMOS).map(([value, label]) => ({ value, label }))}
              valor={tramo}
              alCambiar={(v) => setTramo(v as Tramo)}
              error={errores?.campos.tramo}
            />
          </div>
          <div className="flex items-end gap-2">
            <div className="flex-1">
              <CampoFormulario
                id="etiqueta"
                etiqueta="Etiqueta"
                value={etiqueta}
                maxLength={50}
                onChange={(e) => setEtiqueta(e.target.value)}
                error={errores?.campos.etiqueta}
              />
            </div>
            <Button type="button" variant="outline" onClick={() => void proponer()}>
              Proponer
            </Button>
          </div>
          <CampoFormulario
            id="longitud"
            etiqueta="Longitud (m)"
            inputMode="decimal"
            value={longitud}
            onChange={(e) => setLongitud(e.target.value)}
            error={errores?.campos.longitud_m}
          />
          <Label className="flex items-center gap-2 font-normal">
            <Checkbox checked={cruzado} onCheckedChange={(v) => setCruzado(!!v)} /> Cable cruzado
          </Label>
          {errores?.general && <p className="text-sm text-destructive">{errores.general}</p>}
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={alCerrar}>
            Cancelar
          </Button>
          <Button type="submit" form="form-cable" disabled={guardado.isPending}>
            Guardar
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
