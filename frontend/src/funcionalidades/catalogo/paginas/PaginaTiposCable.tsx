import { useState } from 'react'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { useDetalle } from '@/hooks/useDetalle'
import { DialogoTipoCable } from '../componentes/DialogoTipoCable'
import { PestanasCatalogo } from '../componentes/PestanasCatalogo'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { cable } from '../estilos'
import { useTiposCable } from '../hooks'
import { MEDIOS_CABLE } from '../tipos'

/** Tipos de cable y sus categorías: lo que se elige al registrar una conexión (RF-55). */
export default function PaginaTiposCable() {
  const [registrando, setRegistrando] = useState(false)
  const { data, isPending, isError } = useTiposCable()
  const { detalle, abrir } = useDetalle()

  return (
    <>
      <EncabezadoPagina titulo="Catálogos" descripcion="UTP, fibra, consola… y sus categorías. Se eligen al conectar dos puertos.">
        <Button onClick={() => setRegistrando(true)}>Registrar tipo de cable</Button>
      </EncabezadoPagina>
      <PestanasCatalogo />

      <TablaLista
        columnas={['Tipo de cable', 'Medio', 'Categorías', 'Conexiones']}
        cargando={isPending}
        error={isError}
        vacio={data?.length === 0 && 'No hay tipos de cable registrados.'}
      >
        {data?.map((t) => (
          <FilaLista key={t.id} abierta={detalle?.clase === 'cable' && detalle.id === t.id} alAbrir={() => abrir('cable', t.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                {...cable(t.medio)}
                enlace={(className) => (
                  <EnlaceDetalle clase="cable" id={t.id} className={className}>
                    {t.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell>{MEDIOS_CABLE[t.medio]}</TableCell>
            <TableCell className="whitespace-normal">{t.categorias.map((c) => c.nombre).join(', ') || '—'}</TableCell>
            <TableCell className="tabular-nums">{t.conexiones_count ?? 0}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>

      <DialogoTipoCable abierto={registrando} alCerrar={() => setRegistrando(false)} />
      <VentanaDetalle />
    </>
  )
}
