import { CeldaUbicacion } from '../componentes/CeldaUbicacion'
import { useState } from 'react'
import { FileSpreadsheet, X } from 'lucide-react'
import { Link, useSearchParams } from 'react-router-dom'
import { BotonExportar } from '@/componentes/comunes/BotonExportar'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Badge } from '@/componentes/ui/badge'
import { EnlaceFicha } from '../componentes/EnlaceFicha'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { TableCell } from '@/componentes/ui/table'
import { useTipos } from '@/funcionalidades/catalogo/hooks'
import { FiltrosLugar, SIN_LUGAR } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { VEN_CUSTODIOS } from '@/funcionalidades/organizacion/permisos'
import { useDiferido } from '@/hooks/useDiferido'
import { DialogoRegistro } from '../componentes/DialogoRegistro'
import { EtiquetaEstado } from '../componentes/EtiquetaEstado'
import { conFicha, useFicha } from '../ficha'
import { useDispositivos } from '../hooks'
import { lineasUbicacion, marcaYModelo } from '../textos'
import { ESTADOS, type EstadoDispositivo, type FiltrosDispositivos } from '../tipos'

const TODOS = '0'
const VACIO: FiltrosDispositivos = {
  buscar: '',
  tipo_id: null,
  estado: null,
  pendientes: false,
  page: 1,
  ...SIN_LUGAR,
}

const conTodos = (opciones: { value: string; label: string }[]) => [{ value: TODOS, label: 'Todos' }, ...opciones]
const deLista = (lista?: { id: number; nombre: string }[]) => conTodos((lista ?? []).map((x) => ({ value: String(x.id), label: x.nombre })))
const elegido = (v: string) => (v === TODOS ? null : Number(v))

/** Inventario con búsqueda y filtros por tipo, estado y lugar (RF-10, RF-26). */
export default function PaginaDispositivos() {
  const tienePermiso = useTienePermiso()
  // El buscador de la cabecera abre el inventario con ?buscar= o ?ambiente_id=&ambiente=; el inicio, con ?estado=, ?tipo_id=, ?pendientes=1 o ?por_ubicar=1.
  const [parametros, setParametros] = useSearchParams()
  const [f, setF] = useState<FiltrosDispositivos>(() => ({
    ...VACIO,
    buscar: parametros.get('buscar') ?? '',
    ambiente_id: Number(parametros.get('ambiente_id')) || null,
    // Los indicadores del inicio abren la lista ya filtrada.
    estado: Object.hasOwn(ESTADOS, parametros.get('estado') ?? '') ? (parametros.get('estado') as EstadoDispositivo) : null,
    por_ubicar: parametros.get('por_ubicar') === '1' || undefined,
    tipo_id: Number(parametros.get('tipo_id')) || null,
    pendientes: parametros.get('pendientes') === '1',
  }))
  const [ambienteNombre, setAmbienteNombre] = useState(parametros.get('ambiente'))
  const [registrando, setRegistrando] = useState(false)
  const buscar = useDiferido(f.buscar)
  const tipos = useTipos(null)
  const { data, isPending, isError } = useDispositivos({ ...f, buscar })
  const filtrar = (cambio: Partial<FiltrosDispositivos>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const verCustodios = tienePermiso(VEN_CUSTODIOS)
  const { fichaId, abrir } = useFicha()

  const hayFiltros = JSON.stringify({ ...f, page: 1 }) !== JSON.stringify(VACIO)

  function limpiar() {
    setF(VACIO)
    setAmbienteNombre(null)
    setParametros((p) => new URLSearchParams(conFicha('', Number(p.get('ficha')) || null)), { replace: true })
  }

  return (
    <div>
      <EncabezadoPagina titulo="Dispositivos" descripcion="Equipos, racks y elementos pasivos del inventario.">
        <BotonExportar url="/dispositivos/exportar" filtros={{ ...f, page: null }} />
        {tienePermiso('importacion.ejecutar') && (
          <Button variant="outline" nativeButton={false} render={<Link to="/importacion" />}>
            <FileSpreadsheet /> Importar
          </Button>
        )}
        {tienePermiso('dispositivos.gestionar') && (
          <Button onClick={() => setRegistrando(true)}>Registrar dispositivo</Button>
        )}
      </EncabezadoPagina>
      <DialogoRegistro abierto={registrando} alCerrar={() => setRegistrando(false)} />

      <div className="mb-3 grid gap-3 sm:grid-cols-[1fr_14rem_12rem]">
        <div className="grid gap-2">
          <Label htmlFor="buscar">Buscar</Label>
          <Input
            id="buscar"
            placeholder={verCustodios ? 'Nombre, código, serie, MAC, marca o custodio' : 'Nombre, código, serie, MAC o marca'}
            value={f.buscar}
            onChange={(e) => filtrar({ buscar: e.target.value })}
          />
        </div>
        <CampoSeleccion
          id="tipo"
          etiqueta="Tipo"
          items={deLista(tipos.data)}
          valor={String(f.tipo_id ?? TODOS)}
          alCambiar={(v) => filtrar({ tipo_id: elegido(v) })}
        />
        <CampoSeleccion
          id="estado"
          etiqueta="Estado"
          items={conTodos(Object.entries(ESTADOS).map(([value, label]) => ({ value, label })))}
          valor={f.estado ?? TODOS}
          alCambiar={(v) => filtrar({ estado: v === TODOS ? null : (v as EstadoDispositivo) })}
        />
      </div>
      {ambienteNombre && f.ambiente_id ? (
        <div className="mb-3 flex items-center gap-2 text-sm">
          Ambiente: <Badge variant="secondary">{ambienteNombre}</Badge>
          <Button
            variant="ghost"
            size="icon-sm"
            aria-label="Quitar el ambiente"
            onClick={() => {
              setAmbienteNombre(null)
              filtrar({ ambiente_id: null })
            }}
          >
            <X />
          </Button>
        </div>
      ) : (
        <FiltrosLugar valor={f} alCambiar={filtrar} />
      )}
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <Label className="flex w-fit items-center gap-2 font-normal">
          <Checkbox checked={f.pendientes} onCheckedChange={(v) => filtrar({ pendientes: !!v })} />
          Solo pendientes de código patrimonial
        </Label>
        {hayFiltros && (
          <Button variant="outline" size="sm" onClick={limpiar}>
            Limpiar filtros
          </Button>
        )}
      </div>

      <TablaLista
        columnas={['Equipo', 'Código', 'Marca y modelo', 'Ubicación', 'Estado']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay dispositivos con estos filtros.'}
      >
        {data?.data.map((d) => (
          <FilaLista key={d.id} abierta={d.id === fichaId} alAbrir={() => abrir(d.id)}>
            <TableCell>
              <NombreFila
                icono={iconoDeTipo(d.tipo.icono)}
                tono={tonoDeTipo(d.tipo.icono)}
                detalle={d.tipo.nombre}
                enlace={(className) => (
                  <EnlaceFicha id={d.id} className={className}>
                    {d.nombre}
                  </EnlaceFicha>
                )}
              />
            </TableCell>
            <TableCell>
              {d.codigo_interno}
              <span className="block text-xs text-muted-foreground">
                {d.pendiente_codigo ? <Badge variant="outline">Pendiente</Badge> : d.codigo_patrimonial}
              </span>
            </TableCell>
            <TableCell>{marcaYModelo(d.marca.nombre, d.modelo.nombre)}</TableCell>
            <CeldaUbicacion
              lineas={d.ubicacion ? lineasUbicacion(d.ubicacion.nombre) : null}
              montaje={d.montaje && `${d.montaje.rack.nombre}, ${d.montaje.texto}`}
            />
            <TableCell>
              <EtiquetaEstado estado={d.estado} />
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && (
        <Paginacion
          pagina={data.meta.current_page}
          ultima={data.meta.last_page}
          total={data.meta.total}
          alCambiar={(page) => filtrar({ page })}
        />
      )}
    </div>
  )
}
