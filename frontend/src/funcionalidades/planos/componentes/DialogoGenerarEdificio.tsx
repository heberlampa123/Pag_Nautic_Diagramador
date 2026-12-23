import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { contar } from '@/lib/textos'
import { guardarDibujo } from '../api'
import { pisoGuardado, planosDelEdificio } from '../edificio'
import { generarPlanos } from '../generar'
import type { Plano } from '../tipos'
import { OpcionesGenerar, type OpcionesPlano } from './OpcionesGenerar'

interface Props {
  edificioId: number
  abierto: boolean
  alCerrar: () => void
}

/** Genera y guarda el plano de todos los pisos, con la escalera en el mismo lugar. */
export function DialogoGenerarEdificio(props: Props) {
  return (
    <DialogoFormulario abierto={props.abierto} alCerrar={props.alCerrar}>
      <Contenido {...props} />
    </DialogoFormulario>
  )
}

const nombres = (planos: Plano[]) => planos.map((p) => p.piso.nombre).join(', ')

function Contenido({ edificioId, alCerrar }: Props) {
  const cliente = useQueryClient()
  const [opciones, setOpciones] = useState<OpcionesPlano>({ acomodar: true, escalera: true })
  const [reemplazar, setReemplazar] = useState(false)
  // Siempre lo último guardado: de aquí salen las versiones con las que se guarda.
  const consulta = useQuery({
    queryKey: ['infraestructura', 'planos-edificio', edificioId],
    queryFn: () => planosDelEdificio(edificioId),
    staleTime: 0,
    gcTime: 0,
  })
  const planos = consulta.data ?? []
  const editables = planos.filter((p) => p.puede_editar && p.ambientes.length > 0)
  const conPlano = editables.filter((p) => p.dibujo)
  const vacios = planos.filter((p) => p.ambientes.length === 0)
  const elegidos = editables.filter((p) => reemplazar || !p.dibujo)

  const generar = useMutation({
    mutationFn: async () => {
      const ids = new Set(elegidos.map((p) => p.piso.id))
      const generados = generarPlanos(
        planos.map((p) => pisoGuardado(p, ids.has(p.piso.id), opciones.acomodar && !p.tiene_fondo)),
        opciones.escalera,
      )
      const fallas: { plano: Plano; error: unknown }[] = []
      for (const plano of elegidos) {
        try {
          await guardarDibujo(plano.piso.id, plano.dibujo_version, generados.get(plano.piso.id)!.dibujo)
        } catch (error) {
          fallas.push({ plano, error })
        }
      }
      return { fallas, hechos: elegidos.length - fallas.length, sinEscalera: elegidos.filter((p) => generados.get(p.piso.id)!.sinEscalera) }
    },
    onSuccess: ({ fallas, hechos, sinEscalera }) => {
      void cliente.invalidateQueries({ queryKey: ['infraestructura'] })
      if (hechos) toast.success(`${contar(hechos, 'plano generado', 'planos generados')}.`)
      if (sinEscalera.length) toast.info(`Sin lugar libre para la escalera en: ${nombres(sinEscalera)}. Agréguela en su plano.`)
      if (fallas.length) toast.error(`No se guardó el plano de ${nombres(fallas.map((f) => f.plano))}: ${mensajeError(fallas[0].error)}`)
      if (!fallas.length) alCerrar()
    },
  })

  return (
    <Formulario
      id="form-generar-edificio"
      titulo="Generar los planos del edificio"
      descripcion="El sistema pone los muros, puertas y ventanas de cada piso según sus ambientes, con la escalera en el mismo lugar. Se guardan al generarlos y después puede corregir cada uno."
      enviar={generar.isPending ? 'Generando…' : elegidos.length ? `Generar ${contar(elegidos.length, 'plano', 'planos')}` : 'Generar'}
      deshabilitado={!elegidos.length || generar.isPending || consulta.isFetching}
      error={consulta.error ? mensajeError(consulta.error) : null}
      alEnviar={() => generar.mutate()}
      alCerrar={alCerrar}
    >
      <OpcionesGenerar valor={opciones} alCambiar={setOpciones} aviso="Los pisos con imagen de fondo conservan el lugar de sus ambientes; su escalera puede quedar en otro sitio." />
      {conPlano.length > 0 && (
        <Label className="flex items-start gap-2 font-normal">
          <Checkbox checked={reemplazar} onCheckedChange={(v) => setReemplazar(!!v)} />
          <span>
            Reemplazar también los que ya tienen plano
            <span className="block text-xs text-muted-foreground">{nombres(conPlano)}. Se pierden las correcciones hechas a mano.</span>
          </span>
        </Label>
      )}
      {consulta.isPending && <p className="text-sm text-muted-foreground">Cargando los pisos…</p>}
      {vacios.length > 0 && <p className="text-xs text-muted-foreground">Sin ambientes registrados, no se generan: {nombres(vacios)}.</p>}
    </Formulario>
  )
}
