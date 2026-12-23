import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { Button } from '@/componentes/ui/button'
import { useDiferido } from '@/hooks/useDiferido'
import { DialogoModelo } from '../componentes/DialogoModelo'
import { PestanasCatalogo } from '../componentes/PestanasCatalogo'
import { EtiquetaRevision, TablaModelos } from '../componentes/TablaModelos'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { useMarcas, useTipos } from '../hooks'
import type { FiltrosModelos } from '../tipos'

const TODOS = '0'
const VACIO: FiltrosModelos = { buscar: '', marca_id: null, tipo_id: null, page: 1 }

/** Modelos de dispositivo con sus puertos (RF-09). */
export default function PaginaModelos() {
  const [f, setF] = useState(VACIO)
  const [registrando, setRegistrando] = useState(false)
  const buscar = useDiferido(f.buscar)
  const marcas = useMarcas()
  const tipos = useTipos(null)
  const filtrar = (cambio: Partial<FiltrosModelos>) => setF((d) => ({ ...d, page: 1, ...cambio }))

  return (
    <>
      <EncabezadoPagina titulo="Catálogos" descripcion="Cada modelo define los puertos que tendrán sus equipos.">
        <Button onClick={() => setRegistrando(true)}>Registrar modelo</Button>
      </EncabezadoPagina>
      <PestanasCatalogo />

      <FiltrosLista
        buscar={f.buscar}
        alBuscar={(texto) => filtrar({ buscar: texto })}
        marcador="Nombre del modelo"
        hayFiltros={f.buscar !== '' || f.marca_id !== null || f.tipo_id !== null}
        alLimpiar={() => setF(VACIO)}
      >
        <CampoSeleccion
          id="filtro-marca"
          etiqueta="Marca"
          items={[{ value: TODOS, label: 'Todas' }, ...(marcas.data ?? []).map((m) => ({ value: String(m.id), label: m.nombre }))]}
          valor={String(f.marca_id ?? TODOS)}
          alCambiar={(v) => filtrar({ marca_id: Number(v) || null })}
        />
        <CampoSeleccion
          id="filtro-tipo"
          etiqueta="Tipo"
          items={[{ value: TODOS, label: 'Todos' }, ...(tipos.data ?? []).map((t) => ({ value: String(t.id), label: t.nombre }))]}
          valor={String(f.tipo_id ?? TODOS)}
          alCambiar={(v) => filtrar({ tipo_id: Number(v) || null })}
        />
      </FiltrosLista>

      <TablaModelos
        filtros={{ ...f, buscar }}
        alPaginar={(page) => setF((d) => ({ ...d, page }))}
        vacio="No hay modelos con estos filtros."
        ultima={{ titulo: 'Estado', celda: (m) => <EtiquetaRevision modelo={m} /> }}
      />

      <DialogoModelo marcaId={f.marca_id} tipoId={f.tipo_id} abierto={registrando} alCerrar={() => setRegistrando(false)} />
      <VentanaDetalle />
    </>
  )
}
