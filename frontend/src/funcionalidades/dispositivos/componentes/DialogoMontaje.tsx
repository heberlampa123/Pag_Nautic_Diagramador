import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useMontarDispositivo } from '../hooks'
import type { DatosMontaje, FichaDispositivo } from '../tipos'
import { CamposMontaje } from './CamposMontaje'

interface Props {
  dispositivo: FichaDispositivo
  abierto: boolean
  alCerrar: () => void
}

const desde = (d: FichaDispositivo): DatosMontaje => ({
  rack_id: d.montaje?.rack.id ?? null,
  posicion_rack_u: d.montaje?.posicion ?? null,
  unidades_rack: d.montaje?.unidades ?? null,
})

/** Montar, mover o desmontar en un rack del mismo ambiente, con su motivo (RF-12, RN-10). */
export function DialogoMontaje({ dispositivo, abierto, alCerrar }: Props) {
  const [montaje, setMontaje] = useState<DatosMontaje>(() => desde(dispositivo))
  const [motivo, setMotivo] = useState('')
  const guardado = useMontarDispositivo()
  const errores = guardado.error ? leerErrores(guardado.error) : null

  useEffect(() => {
    if (abierto) {
      setMontaje(desde(dispositivo))
      setMotivo('')
      guardado.reset()
    }
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto])

  function enviar() {
    guardado.mutate(
      { id: dispositivo.id, datos: { ...montaje, motivo } },
      {
        onSuccess: (d) => {
          toast.success(d.montaje ? `«${d.nombre}» montado en ${d.montaje.rack.nombre}, ${d.montaje.texto}.` : `«${d.nombre}» quedó sin montar.`)
          alCerrar()
        },
      },
    )
  }

  return (
    <DialogoFormulario abierto={abierto} alCerrar={alCerrar} ancha>
      <Formulario
        id="form-montaje"
        titulo="Montaje en rack"
        descripcion="Solo en racks de su ambiente. Para llevarlo a otro ambiente se cambia su ubicación."
        enviar="Guardar"
        deshabilitado={guardado.isPending}
        error={errores?.general ?? errores?.campos.dispositivo}
        alEnviar={enviar}
        alCerrar={alCerrar}
      >
        <CamposMontaje
          ambienteId={dispositivo.ubicacion?.ambiente_id ?? null}
          valor={montaje}
          alCambiar={(c) => setMontaje((m) => ({ ...m, ...c }))}
          unidadesModelo={dispositivo.modelo.unidades_rack}
          dispositivoId={dispositivo.id}
          errores={errores?.campos ?? {}}
        />
        <div className="grid gap-2">
          <Label htmlFor="motivo-montaje">Motivo</Label>
          <Textarea
            id="motivo-montaje"
            value={motivo}
            maxLength={500}
            aria-invalid={!!errores?.campos.motivo}
            onChange={(e) => setMotivo(e.target.value)}
          />
          {errores?.campos.motivo && <p className="text-sm text-destructive">{errores.campos.motivo}</p>}
        </div>
      </Formulario>
    </DialogoFormulario>
  )
}
