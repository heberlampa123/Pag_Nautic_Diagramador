import { useState } from 'react'
import type { UseMutationResult } from '@tanstack/react-query'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDetalle } from '@/hooks/useDetalle'
import { useGuardarCategoria, useGuardarMarca } from '../hooks'

interface ConNombre {
  id: number
  nombre: string
}

interface Props {
  abierto: boolean
  /** Sin él, se registra uno nuevo. */
  actual?: ConNombre
  alCerrar: () => void
}

/** De una marca o una categoría solo se guarda su nombre. */
export const DialogoMarca = (props: Props) => <DialogoNombre {...props} clase="marca" guardar={useGuardarMarca()} />
export const DialogoCategoria = (props: Props) => <DialogoNombre {...props} clase="categoria" guardar={useGuardarCategoria()} />

const TEXTOS = {
  marca: { nueva: 'Registrar marca', editar: 'Editar marca', descripcion: 'Fabricante de los modelos.' },
  categoria: { nueva: 'Registrar categoría', editar: 'Editar categoría', descripcion: 'Agrupa tipos de dispositivo.' },
}

type PropsNombre = Props & { clase: keyof typeof TEXTOS; guardar: UseMutationResult<ConNombre, Error, { id?: number; nombre: string }> }

function DialogoNombre({ abierto, alCerrar, guardar, ...props }: PropsNombre) {
  function cerrar() {
    guardar.reset()
    alCerrar()
  }
  return (
    <DialogoFormulario abierto={abierto} alCerrar={cerrar}>
      <Campos {...props} guardar={guardar} alCerrar={cerrar} />
    </DialogoFormulario>
  )
}

function Campos({ clase, actual, guardar, alCerrar }: Omit<PropsNombre, 'abierto'>) {
  const { abrir } = useDetalle()
  const [nombre, setNombre] = useState(actual?.nombre ?? '')
  const errores = guardar.error ? leerErrores(guardar.error) : null
  const textos = TEXTOS[clase]

  return (
    <Formulario
      id={`form-${clase}`}
      titulo={actual ? textos.editar : textos.nueva}
      descripcion={textos.descripcion}
      enviar={actual ? 'Guardar' : 'Registrar'}
      deshabilitado={guardar.isPending}
      error={errores?.general}
      alEnviar={() =>
        guardar.mutate(
          { id: actual?.id, nombre },
          {
            onSuccess: (r) => {
              if (actual) toast.success(`«${r.nombre}» guardada.`)
              else toast.success(`«${r.nombre}» registrada.`, { action: { label: 'Ver detalles', onClick: () => abrir(clase, r.id) } })
              alCerrar()
            },
          },
        )
      }
      alCerrar={alCerrar}
    >
      <CampoFormulario id="nombre" etiqueta="Nombre" autoFocus value={nombre} error={errores?.campos.nombre} onChange={(e) => setNombre(e.target.value)} />
    </Formulario>
  )
}
