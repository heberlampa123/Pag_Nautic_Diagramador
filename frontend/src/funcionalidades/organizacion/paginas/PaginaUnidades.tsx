import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { simple } from '@/lib/textos'
import { DialogoUnidad, type ModoUnidad } from '../componentes/DialogoUnidad'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { EtiquetaActivo } from '../componentes/EstadoActivo'
import { PestanasOrganizacion } from '../componentes/PestanasOrganizacion'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { useDetalle } from '@/hooks/useDetalle'
import { ESTADOS, UNIDAD } from '../estilos'
import { useArbolUnidades } from '../hooks'
import type { Estado } from '../tipos'

/** Unidades organizacionales en árbol (RF-42). */
export default function PaginaUnidades() {
  const [buscar, setBuscar] = useState('')
  const [estado, setEstado] = useState<Estado>('activos')
  const [dialogo, setDialogo] = useState<ModoUnidad | null>(null)
  const { arbol, isPending, isError } = useArbolUnidades(estado)
  const { detalle, abrir } = useDetalle()

  const texto = simple(buscar.trim())
  const filas = texto ? arbol?.filter((u) => simple(`${u.nombre} ${u.codigo ?? ''}`).includes(texto)) : arbol
  const hayFiltros = buscar !== '' || estado !== 'activos'

  return (
    <>
      <EncabezadoPagina titulo="Unidades y custodios" descripcion="Carreras, direcciones y unidades; cada ambiente puede tener una responsable.">
        <Button onClick={() => setDialogo({ modo: 'registrar' })}>Registrar unidad</Button>
      </EncabezadoPagina>
      <PestanasOrganizacion />

      <FiltrosLista
        buscar={buscar}
        alBuscar={setBuscar}
        marcador="Nombre o código"
        hayFiltros={hayFiltros}
        alLimpiar={() => {
          setBuscar('')
          setEstado('activos')
        }}
      >
        <CampoSeleccion id="estado" etiqueta="Estado" items={ESTADOS} valor={estado} alCambiar={(e) => setEstado(e as Estado)} />
      </FiltrosLista>

      <TablaLista
        columnas={['Unidad', 'Código', 'Custodios', 'Ambientes', 'Estado']}
        cargando={isPending}
        error={isError}
        vacio={filas?.length === 0 && 'No hay unidades con estos filtros.'}
      >
        {filas?.map((u) => (
          <FilaLista key={u.id} abierta={detalle?.clase === 'unidad' && detalle.id === u.id} alAbrir={() => abrir('unidad', u.id)}>
            <TableCell className="whitespace-normal" style={texto ? undefined : { paddingLeft: `${0.75 + u.profundidad * 1.75}rem` }}>
              <NombreFila
                {...UNIDAD}
                // Al buscar no se ve el árbol: cada una dice de cuál depende.
                detalle={texto && u.profundidad > 0 ? u.ruta.slice(0, -(u.nombre.length + 3)) : undefined}
                enlace={(className) => (
                  <EnlaceDetalle clase="unidad" id={u.id} className={className}>
                    {u.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell>{u.codigo ?? '—'}</TableCell>
            <TableCell className="tabular-nums">{u.custodios_count ?? 0}</TableCell>
            <TableCell className="tabular-nums">{u.ambientes_count ?? 0}</TableCell>
            <TableCell>
              <EtiquetaActivo clase="unidad" activo={u.activo} />
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>

      <DialogoUnidad abierto={dialogo} alCerrar={() => setDialogo(null)} />
      <VentanaDetalle />
    </>
  )
}
