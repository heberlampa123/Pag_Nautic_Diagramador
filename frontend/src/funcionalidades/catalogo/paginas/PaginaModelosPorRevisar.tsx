import { useState } from 'react'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { PestanasCatalogo } from '../componentes/PestanasCatalogo'
import { TablaModelos } from '../componentes/TablaModelos'
import { VentanaDetalle } from '../componentes/VentanaDetalle'

/** Modelos que crearon los técnicos: en sus detalles se aprueban, corrigen o fusionan (RF-50). */
export default function PaginaModelosPorRevisar() {
  const [page, setPage] = useState(1)
  return (
    <>
      <EncabezadoPagina titulo="Catálogos" descripcion="Modelos creados al registrar equipos; ya están en uso y falta revisarlos." />
      <PestanasCatalogo />
      <TablaModelos
        filtros={{ buscar: '', marca_id: null, tipo_id: null, page, por_revisar: true }}
        alPaginar={setPage}
        vacio="No hay modelos por revisar."
        ultima={{ titulo: 'Registrado por', celda: (m) => m.creado_por ?? '—' }}
      />
      <VentanaDetalle />
    </>
  )
}
