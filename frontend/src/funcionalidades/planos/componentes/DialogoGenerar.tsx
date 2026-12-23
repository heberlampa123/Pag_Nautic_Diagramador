import { useState } from 'react'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { OpcionesGenerar, type OpcionesPlano } from './OpcionesGenerar'

interface Props {
  abierto: boolean
  alCerrar: () => void
  /** Con imagen de fondo, los ambientes ya están puestos sobre ella. */
  tieneFondo: boolean
  tieneDibujo: boolean
  generando: boolean
  alGenerar: (o: OpcionesPlano) => void
}

export function DialogoGenerar(props: Props) {
  return (
    <DialogoFormulario abierto={props.abierto} alCerrar={props.alCerrar}>
      <Contenido {...props} />
    </DialogoFormulario>
  )
}

function Contenido({ alCerrar, tieneFondo, tieneDibujo, generando, alGenerar }: Props) {
  const [opciones, setOpciones] = useState<OpcionesPlano>({ acomodar: !tieneFondo, escalera: true })
  return (
    <Formulario
      id="form-generar-plano"
      titulo="Generar plano"
      descripcion={`El sistema pone los muros, puertas y ventanas según los ambientes del piso. Podrá corregirlo antes de guardar.${tieneDibujo ? ' Reemplaza el plano actual y sus correcciones.' : ''}`}
      enviar={generando ? 'Generando…' : 'Generar'}
      deshabilitado={generando}
      alEnviar={() => alGenerar(opciones)}
      alCerrar={alCerrar}
    >
      <OpcionesGenerar valor={opciones} alCambiar={setOpciones} aviso={tieneFondo ? 'Los ambientes dejarán de coincidir con la imagen de fondo.' : undefined} />
    </Formulario>
  )
}
