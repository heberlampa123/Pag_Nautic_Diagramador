import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { contar } from '@/lib/textos'
import { useDetalle } from '@/hooks/useDetalle'
import { useFusionarModelo, useModelos } from '../hooks'
import type { ModeloDispositivo } from '../tipos'

interface Props {
  modelo: ModeloDispositivo
  abierto: boolean
  alCerrar: () => void
}

/** Fusiona el modelo por revisar con el correcto, del mismo tipo (RN-49). */
export function DialogoFusion({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar}>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

function Campos({ modelo, alCerrar }: Omit<Props, 'abierto'>) {
  const { abrir } = useDetalle()
  const [destino, setDestino] = useState<string | null>(null)
  const candidatos = useModelos({ buscar: '', marca_id: null, tipo_id: modelo.tipo.id, page: 1, por_pagina: 100 })
  const fusion = useFusionarModelo()
  const errores = fusion.error ? leerErrores(fusion.error) : null
  const items = (candidatos.data?.data ?? [])
    .filter((m) => m.id !== modelo.id)
    .map((m) => ({ value: String(m.id), label: `${marcaYModelo(m.marca.nombre, m.nombre)}${m.estado_revision === 'por_revisar' ? ' (por revisar)' : ''}` }))

  return (
    <Formulario
      id="form-fusion"
      titulo={`Fusionar ${marcaYModelo(modelo.marca.nombre, modelo.nombre)}`}
      descripcion={`${contar(modelo.dispositivos_count ?? 0, 'equipo pasa', 'equipos pasan')} al modelo correcto, con registro en su historial, y este modelo se elimina.`}
      enviar="Fusionar"
      peligroso
      deshabilitado={!destino || fusion.isPending}
      error={errores?.general ?? errores?.campos.modelo}
      alEnviar={() =>
        fusion.mutate(
          { id: modelo.id, destinoId: Number(destino) },
          {
            onSuccess: (m) => {
              toast.success(`Fusionado con «${marcaYModelo(m.marca.nombre, m.nombre)}»: sus equipos ya están en ese modelo.`)
              alCerrar()
              // El que se veía ya no existe: se muestra el correcto.
              abrir('modelo', m.id)
            },
          },
        )
      }
      alCerrar={alCerrar}
    >
      <CampoSeleccion
        id="destino"
        etiqueta="Modelo correcto"
        items={items}
        valor={destino}
        alCambiar={setDestino}
        marcador={candidatos.data && items.length === 0 ? 'No hay otros modelos de este tipo' : undefined}
        error={errores?.campos.destino_id}
      />
    </Formulario>
  )
}
