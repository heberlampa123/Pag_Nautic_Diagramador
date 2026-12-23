import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CircleCheck, FileDown, FileSpreadsheet, MapPin, TriangleAlert } from 'lucide-react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { Button } from '@/componentes/ui/button'
import { Indicadores } from '@/funcionalidades/reportes/componentes/Indicadores'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { contar } from '@/lib/textos'
import { confirmarImportacion, descargarCorrecciones, revisarArchivo } from '../api'
import { FilasRevisadas } from '../componentes/FilasRevisadas'
import { PasoArchivo } from '../componentes/PasoArchivo'
import { Pasos } from '../componentes/Pasos'
import type { Decision, Revision } from '../tipos'

type Grupo = 'errores' | 'nuevos' | 'existentes'

/** Primero los equipos con datos distintos, que son los que piden una decisión. */
const filasDe = (r: Revision, grupo: Grupo) =>
  [...r.dispositivos.filter((f) => f.cambios?.length), ...r.dispositivos.filter((f) => !f.cambios?.length), ...r.estructura].filter((f) =>
    grupo === 'errores' ? f.estado === 'error' : grupo === 'nuevos' ? f.estado === 'nuevo' : f.estado === 'existente' || f.estado === 'conflicto',
  )

const equipos = (n: number) => contar(n, 'equipo', 'equipos')
const lugares = (n: number) => contar(n, 'lugar', 'lugares')
const unir = (partes: (string | false)[], con: string) => partes.filter(Boolean).join(con)

/** Importación de equipos y lugares desde Excel o CSV: archivo, revisión y resultado (RF-13). */
export default function PaginaImportacion() {
  const [archivo, setArchivo] = useState('')
  const [revision, setRevision] = useState<Revision | null>(null)
  const [resultado, setResultado] = useState<Revision | null>(null)
  const revisar = useMutation({ mutationFn: revisarArchivo })

  function subir(elegido: File) {
    setArchivo(elegido.name)
    revisar.mutate(elegido, { onSuccess: setRevision })
  }

  function reiniciar() {
    setRevision(null)
    setResultado(null)
    revisar.reset()
  }

  return (
    <>
      <EncabezadoPagina titulo="Importación" descripcion="Registre muchos equipos a la vez desde una planilla de Excel." />
      <Pasos actual={resultado ? 2 : revision ? 1 : 0} />
      {resultado ? (
        <Resultado resultado={resultado} alReiniciar={reiniciar} />
      ) : revision ? (
        <Revisar archivo={archivo} revision={revision} alGuardar={setResultado} alReiniciar={reiniciar} />
      ) : (
        <PasoArchivo revisando={revisar.isPending} error={revisar.error && mensajeError(revisar.error)} alElegir={subir} />
      )}
    </>
  )
}

interface PropsRevisar {
  archivo: string
  revision: Revision
  alGuardar: (r: Revision) => void
  alReiniciar: () => void
}

function Revisar({ archivo, revision, alGuardar, alReiniciar }: PropsRevisar) {
  const r = revision.resumen
  // Se abre en lo que necesita atención: primero los errores y luego lo que hay que decidir.
  const [grupo, setGrupo] = useState<Grupo>(r.errores ? 'errores' : r.conflictos || !(r.dispositivos_nuevos + r.lugares_nuevos) ? 'existentes' : 'nuevos')
  const [decisiones, setDecisiones] = useState<Record<number, Decision>>({})
  const cliente = useQueryClient()
  const confirmar = useMutation({ mutationFn: () => confirmarImportacion(revision.token!, decisiones) })
  const filas = filasDe(revision, grupo)
  const conCambios = revision.dispositivos.filter((f) => f.cambios?.length)
  const actualizados = conCambios.filter((f) => decisiones[f.fila] === 'actualizar').length
  const registra = unir([r.dispositivos_nuevos > 0 && equipos(r.dispositivos_nuevos), r.lugares_nuevos > 0 && lugares(r.lugares_nuevos)], ' y ')
  const hara = unir([registra && `registrar ${registra}`, actualizados > 0 && `actualizar ${equipos(actualizados)}`], registra.includes(' y ') ? ', y ' : ' y ')

  const decidirTodos = (d: Decision) => setDecisiones(Object.fromEntries(conCambios.map((f) => [f.fila, d])))

  function guardar() {
    confirmar.mutate(undefined, {
      onSuccess: (guardado) => {
        alGuardar(guardado)
        cliente.invalidateQueries()
      },
      onError: (e) => toast.error(mensajeError(e)),
    })
  }

  return (
    <>
      <section className="mb-4 flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4 shadow-xs">
        {r.errores ? <TriangleAlert className="size-8 shrink-0 text-red-500" aria-hidden /> : <CircleCheck className="size-8 shrink-0 text-emerald-500" aria-hidden />}
        <div className="min-w-0 flex-1 basis-64">
          <h3 className="font-semibold">
            {r.errores ? `Hay ${contar(r.errores, 'fila', 'filas')} por corregir` : hara ? `Todo en orden: se va a ${hara}` : 'No hay nada nuevo para guardar'}
          </h3>
          <p className="text-sm break-words text-muted-foreground">
            {r.errores ? 'Todavía no se guardó nada. Descargue las correcciones, arregle las celdas en rojo y suba ese mismo archivo.' : archivo}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" disabled={confirmar.isPending} onClick={alReiniciar}>
            <FileSpreadsheet /> Subir otro archivo
          </Button>
          {r.errores ? (
            <Button onClick={() => descargarCorrecciones(revision.token!).catch((e) => toast.error(mensajeError(e)))}>
              <FileDown /> Descargar correcciones
            </Button>
          ) : (
            <Button disabled={!hara || confirmar.isPending} onClick={guardar}>
              {confirmar.isPending ? 'Guardando…' : 'Confirmar importación'}
            </Button>
          )}
        </div>
      </section>

      <Indicadores
        elegido={grupo}
        alElegir={(id) => setGrupo(id as Grupo)}
        indicadores={[
          { id: 'errores', texto: 'Por corregir', valor: r.errores, color: 'rojo' },
          { id: 'nuevos', texto: 'Nuevos', valor: r.dispositivos_nuevos + r.lugares_nuevos, color: 'verde' },
          { id: 'existentes', texto: 'Ya existen', valor: r.conflictos + r.lugares_existentes, color: 'ambar' },
        ]}
      />
      {grupo === 'existentes' && conCambios.length > 0 && (
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
          <p className="text-muted-foreground">{contar(conCambios.length, 'equipo ya registrado trae', 'equipos ya registrados traen')} otros datos en el archivo. Elija si los mantiene o los actualiza.</p>
          {conCambios.length > 1 && (
            <div className="flex gap-2">
              <Button size="sm" variant="outline" onClick={() => decidirTodos('omitir')}>
                Mantener todos
              </Button>
              <Button size="sm" variant="outline" onClick={() => decidirTodos('actualizar')}>
                Actualizar todos
              </Button>
            </div>
          )}
        </div>
      )}
      {filas.length ? (
        <FilasRevisadas key={grupo} filas={filas} decisiones={decisiones} alDecidir={(fila, d) => setDecisiones((x) => ({ ...x, [fila]: d }))} />
      ) : (
        <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">
          {grupo === 'errores' ? 'Ninguna fila tiene errores.' : grupo === 'nuevos' ? 'El archivo no trae nada nuevo.' : 'Nada del archivo estaba registrado.'}
        </p>
      )}
    </>
  )
}

function Resultado({ resultado, alReiniciar }: { resultado: Revision; alReiniciar: () => void }) {
  const r = resultado.resumen
  const guardadas = [...resultado.dispositivos.filter((f) => f.estado === 'nuevo' || f.decision === 'actualizar'), ...resultado.estructura.filter((f) => f.estado === 'nuevo')]

  return (
    <>
      <section className="mb-4 flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4 shadow-xs">
        <CircleCheck className="size-8 shrink-0 text-emerald-500" aria-hidden />
        <div className="min-w-0 flex-1 basis-64">
          <h3 className="font-semibold">Importación guardada</h3>
          <p className="text-sm text-muted-foreground">
            {r.por_ubicar > 0
              ? `${contar(r.por_ubicar, 'equipo quedó', 'equipos quedaron')} por ubicar: colóquelos en su ambiente desde la Topología física.`
              : 'Presione el nombre de un equipo para ver sus detalles.'}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={alReiniciar}>
            <FileSpreadsheet /> Importar otro archivo
          </Button>
          {r.por_ubicar > 0 && (
            <Button nativeButton={false} render={<Link to="/topologia-fisica" />}>
              <MapPin /> Ubicar equipos
            </Button>
          )}
        </div>
      </section>
      <Indicadores
        indicadores={[
          { id: 'equipos', texto: 'Equipos registrados', valor: r.dispositivos_nuevos, color: 'verde' },
          { id: 'actualizados', texto: 'Equipos actualizados', valor: r.actualizados, color: 'azul' },
          { id: 'lugares', texto: 'Lugares creados', valor: r.lugares_nuevos, color: 'violeta' },
        ]}
      />
      <FilasRevisadas filas={guardadas} />
    </>
  )
}
