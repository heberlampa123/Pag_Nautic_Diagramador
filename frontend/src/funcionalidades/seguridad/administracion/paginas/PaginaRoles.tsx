import { useState } from 'react'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { useDetalle } from '@/hooks/useDetalle'
import { DialogoRol } from '../componentes/DialogoRol'
import { PestanasSeguridad } from '../componentes/PestanasSeguridad'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { ROL } from '../estilos'
import { useRoles } from '../hooks'

/** Conjuntos de permisos (RF-33). Son pocos: sin buscador. */
export default function PaginaRoles() {
  const { data, isPending, isError } = useRoles()
  const [registrando, setRegistrando] = useState(false)
  const { detalle, abrir } = useDetalle()

  return (
    <>
      <EncabezadoPagina titulo="Usuarios y roles" descripcion="Un rol reúne permisos; al asignarlo a un usuario se elige dónde vale.">
        <Button onClick={() => setRegistrando(true)}>Registrar rol</Button>
      </EncabezadoPagina>
      <PestanasSeguridad />

      <TablaLista columnas={['Rol', 'Descripción', 'Permisos', 'Usuarios']} cargando={isPending} error={isError}>
        {data?.map((r) => (
          <FilaLista key={r.id} abierta={detalle?.clase === 'rol' && detalle.id === r.id} alAbrir={() => abrir('rol', r.id)}>
            <TableCell>
              <NombreFila
                {...ROL}
                detalle={r.es_sistema ? 'Predefinido' : 'Propio'}
                enlace={(className) => (
                  <EnlaceDetalle clase="rol" id={r.id} className={className}>
                    {r.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell className="whitespace-normal text-muted-foreground">{r.descripcion ?? '—'}</TableCell>
            <TableCell className="tabular-nums">{r.permisos_count}</TableCell>
            <TableCell className="tabular-nums">{r.usuarios_count}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>

      <DialogoRol abierto={registrando} alCerrar={() => setRegistrando(false)} />
      <VentanaDetalle />
    </>
  )
}
