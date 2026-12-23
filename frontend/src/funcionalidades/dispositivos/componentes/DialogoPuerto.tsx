import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Checkbox } from '@/componentes/ui/checkbox'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useActualizarInterfaz } from '../hooks'
import type { Interfaz } from '../tipos'

interface Props {
  dispositivoId: number
  puerto: Interfaz | null
  alCerrar: () => void
}

/** MAC, transceptor e inhabilitación de un puerto (RF-11). */
export function DialogoPuerto({ dispositivoId, puerto, alCerrar }: Props) {
  const [transceptor, setTransceptor] = useState('')
  const [mac, setMac] = useState('')
  const [habilitada, setHabilitada] = useState(true)
  const guardado = useActualizarInterfaz()
  const errores = guardado.error ? leerErrores(guardado.error) : null

  useEffect(() => {
    if (puerto) {
      setTransceptor(puerto.transceptor ?? '')
      setMac(puerto.direccion_mac ?? '')
      setHabilitada(puerto.habilitada)
      guardado.reset()
    }
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [puerto])

  function enviar() {
    guardado.mutate(
      { id: dispositivoId, interfazId: puerto!.id, datos: { transceptor: transceptor.trim() || null, direccion_mac: mac.trim() || null, habilitada } },
      {
        onSuccess: (i) => {
          toast.success(`Puerto «${i.nombre}» guardado.`)
          alCerrar()
        },
      },
    )
  }

  return (
    <DialogoFormulario abierto={!!puerto} alCerrar={alCerrar}>
      <Formulario
        id="form-puerto"
        titulo={`Puerto ${puerto?.nombre}`}
        descripcion="Un puerto inhabilitado no admite conexiones."
        enviar="Guardar"
        deshabilitado={guardado.isPending}
        error={errores?.general ?? errores?.campos.dispositivo}
        alEnviar={enviar}
        alCerrar={alCerrar}
      >
        {puerto?.admite_mac && (
          <CampoFormulario
            id="mac-puerto"
            etiqueta="MAC del puerto (opcional)"
            placeholder="AA:BB:CC:DD:EE:FF"
            className="font-mono"
            value={mac}
            error={errores?.campos.direccion_mac}
            onChange={(e) => setMac(e.target.value)}
          />
        )}
        {puerto?.admite_transceptor && (
          <CampoFormulario
            id="transceptor"
            etiqueta="Transceptor (opcional)"
            placeholder="SFP 1000BASE-LX"
            value={transceptor}
            error={errores?.campos.transceptor}
            onChange={(e) => setTransceptor(e.target.value)}
          />
        )}
        <Label className="flex w-fit items-center gap-2 font-normal">
          <Checkbox checked={habilitada} onCheckedChange={(v) => setHabilitada(!!v)} />
          Habilitado
        </Label>
      </Formulario>
    </DialogoFormulario>
  )
}
