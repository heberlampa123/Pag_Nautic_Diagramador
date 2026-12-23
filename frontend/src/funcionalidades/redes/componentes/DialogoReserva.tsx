import { useState } from 'react'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useReservarIp } from '../hooks'

interface Props {
  red: { id: number; red: string }
  /** IP propuesta; nulo: cerrado. */
  ip: string | null
  alCerrar: () => void
}

export function DialogoReserva({ red, ip, alCerrar }: Props) {
  return (
    <DialogoFormulario abierto={ip !== null} alCerrar={alCerrar}>
      {ip !== null && <Campos red={red} ip={ip} alCerrar={alCerrar} />}
    </DialogoFormulario>
  )
}

function Campos({ red, ip, alCerrar }: Props & { ip: string }) {
  const [direccion, setDireccion] = useState(ip)
  const [motivo, setMotivo] = useState('')
  const reservar = useReservarIp()
  const errores = reservar.error ? leerErrores(reservar.error) : null

  return (
    <Formulario
      id="form-reserva"
      titulo="Reservar IP"
      descripcion={`Queda apartada en la red ${red.red}: el DHCP simulado no la entrega y se avisa a quien quiera usarla.`}
      enviar="Reservar"
      deshabilitado={reservar.isPending}
      error={errores?.general}
      alCerrar={alCerrar}
      alEnviar={() =>
        reservar.mutate(
          { redId: red.id, direccion: direccion.trim(), motivo: motivo.trim() },
          {
            onSuccess: () => {
              toast.success(`IP ${direccion.trim()} reservada.`)
              alCerrar()
            },
          },
        )
      }
    >
      <CampoFormulario id="direccion" etiqueta="IP" className="font-mono" value={direccion} error={errores?.campos.direccion} onChange={(e) => setDireccion(e.target.value)} />
      <CampoFormulario
        id="motivo"
        etiqueta="Para qué se reserva"
        autoFocus
        maxLength={150}
        placeholder="Futura cámara de la entrada"
        value={motivo}
        error={errores?.campos.motivo}
        onChange={(e) => setMotivo(e.target.value)}
      />
    </Formulario>
  )
}
