import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { useDetalle } from '@/hooks/useDetalle'
import { simple } from '@/lib/textos'
import { DialogoTipo } from '../componentes/DialogoTipo'
import { PestanasCatalogo } from '../componentes/PestanasCatalogo'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { useCategorias, useTipos } from '../hooks'
import { iconoDeTipo, tonoDeTipo } from '../iconos'
import { claseDeTipo } from '../tipos'

const TODAS = '0'

/** Tipos de dispositivo (RF-08). */
export default function PaginaTipos() {
  const [buscar, setBuscar] = useState('')
  const [categoria, setCategoria] = useState(TODAS)
  const [registrando, setRegistrando] = useState(false)
  const categorias = useCategorias()
  const { data, isPending, isError } = useTipos(Number(categoria) || null)
  const { detalle, abrir } = useDetalle()
  const texto = simple(buscar.trim())
  const filas = data?.filter((t) => simple(`${t.nombre} ${t.prefijo_nombre ?? ''}`).includes(texto))

  return (
    <>
      <EncabezadoPagina titulo="Catálogos" descripcion="Cada tipo de dispositivo tiene su ícono y los atributos técnicos que se piden al registrarlo.">
        <Button onClick={() => setRegistrando(true)}>Registrar tipo</Button>
      </EncabezadoPagina>
      <PestanasCatalogo />

      <FiltrosLista
        buscar={buscar}
        alBuscar={setBuscar}
        marcador="Nombre o prefijo"
        hayFiltros={buscar !== '' || categoria !== TODAS}
        alLimpiar={() => {
          setBuscar('')
          setCategoria(TODAS)
        }}
      >
        <CampoSeleccion
          id="filtro-categoria"
          etiqueta="Categoría"
          items={[{ value: TODAS, label: 'Todas' }, ...(categorias.data ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))]}
          valor={categoria}
          alCambiar={setCategoria}
        />
      </FiltrosLista>

      <TablaLista
        columnas={['Tipo', 'Categoría', 'Clase', 'Prefijo', 'Atributos', 'Modelos']}
        cargando={isPending}
        error={isError}
        vacio={filas?.length === 0 && 'No hay tipos con estos filtros.'}
      >
        {filas?.map((t) => (
          <FilaLista key={t.id} abierta={detalle?.clase === 'tipo' && detalle.id === t.id} alAbrir={() => abrir('tipo', t.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                icono={iconoDeTipo(t.icono)}
                tono={tonoDeTipo(t.icono)}
                enlace={(className) => (
                  <EnlaceDetalle clase="tipo" id={t.id} className={className}>
                    {t.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell>{t.categoria.nombre}</TableCell>
            <TableCell>{claseDeTipo(t)}</TableCell>
            <TableCell>{t.prefijo_nombre ?? '—'}</TableCell>
            <TableCell className="tabular-nums">{t.atributos_count ?? 0}</TableCell>
            <TableCell className="tabular-nums">{t.modelos_count ?? 0}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>

      <DialogoTipo categoriaId={Number(categoria) || undefined} abierto={registrando} alCerrar={() => setRegistrando(false)} />
      <VentanaDetalle />
    </>
  )
}
