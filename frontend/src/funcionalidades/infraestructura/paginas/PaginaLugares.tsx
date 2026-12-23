import { ArrowLeft, Copy, Map as IconoPlano, Pencil, WandSparkles } from 'lucide-react'
import { lazy, Suspense, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { PaginaNoEncontrada, PaginaSinAcceso } from '@/componentes/comunes/PaginasEstado'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { isAxiosError } from 'axios'
import { DialogoLugar } from '../componentes/DialogoLugar'
import { DialogoTrasladoPiso } from '../componentes/DialogoTrasladoPiso'
import { TarjetaLugar } from '../componentes/TarjetaLugar'
import { EdificioGrafico, PisoGrafico } from '../componentes/VistaGraficaLugar'
import { useDarDeBaja, useLugar, useLugares, useReactivar } from '../hooks'
import { NIVELES, type Lugar, type Nivel, type Padre } from '../tipos'

const DialogoGenerarEdificio = lazy(() =>
  import('@/funcionalidades/planos/componentes/DialogoGenerarEdificio').then((m) => ({ default: m.DialogoGenerarEdificio })),
)

const CONTENEDORES = ['sede', 'edificio', 'piso'] as const
const VOLVER = { sede: 'Volver a las sedes', edificio: 'Volver a la sede', piso: 'Volver al edificio' }

/**
 * Navegación Sede › Edificio › Piso › Ambiente (RF-06): /infraestructura lista las sedes y
 * /infraestructura/:nivel/:id lo que contiene ese lugar. Sedes y edificios van en tarjetas; edificio y piso, dibujados.
 */
export default function PaginaLugares() {
  const params = useParams<{ nivel?: string; id?: string }>()
  const nivelPadre = CONTENEDORES.find((n) => n === params.nivel) ?? null
  const idPadre = Number(params.id ?? 0)
  const padre: Padre = nivelPadre ? { nivel: nivelPadre, id: idPadre } : null
  const nivelHijo: Nivel = padre ? NIVELES[padre.nivel].hijo! : 'sede'

  const tienePermiso = useTienePermiso()
  const [bajas, setBajas] = useState(false)
  const [dialogo, setDialogo] = useState<{ abierto: boolean; lugar: Lugar | null }>({ abierto: false, lugar: null })
  const [traslado, setTraslado] = useState(false)
  const [generar, setGenerar] = useState(false)
  const actual = useLugar(nivelPadre, idPadre)
  const lista = useLugares(padre, bajas)
  const baja = useDarDeBaja()
  const reactivar = useReactivar()

  if (params.nivel && (!nivelPadre || !(idPadre > 0))) return <PaginaNoEncontrada />
  if (isAxiosError(actual.error) && actual.error.response?.status === 403) return <PaginaSinAcceso />
  if (isAxiosError(actual.error) && actual.error.response?.status === 404) return <PaginaNoEncontrada />

  // Crear sedes requiere el permiso en toda la institución; el servidor lo vuelve a verificar.
  const puedeCrear = padre ? !!actual.data?.puede_gestionar && !actual.data.dado_de_baja : tienePermiso('infraestructura.gestionar')
  const { singular, plural, genero } = NIVELES[nivelHijo]
  const contenedor = actual.data?.ruta?.at(-2)
  const volver = contenedor ? `/infraestructura/${contenedor.nivel}/${contenedor.id}` : '/infraestructura'

  function accion(fn: typeof baja.mutate, l: Lugar, exito: string) {
    fn({ nivel: l.nivel, id: l.id }, { onSuccess: () => toast.success(exito), onError: (e) => toast.error(mensajeError(e)) })
  }

  /** Editar, dar de baja o reactivar: en las tarjetas y, con borde, al pie del panel de la vista gráfica. */
  const acciones = (l: Lugar, alPie = false) =>
    l.puede_gestionar && !l.es_area_comun ? (
      <>
        {!l.dado_de_baja && (
          <Button variant={alPie ? 'outline' : 'ghost'} size={alPie ? 'default' : 'sm'} onClick={() => setDialogo({ abierto: true, lugar: l })}>
            <Pencil /> Editar
          </Button>
        )}
        {l.dado_de_baja ? (
          <Button variant="ghost" size="sm" onClick={() => accion(reactivar.mutate, l, `«${l.nombre}» reactivad${NIVELES[l.nivel].genero}.`)}>
            Reactivar
          </Button>
        ) : (
          <Confirmacion
            disparador={<Button variant={alPie ? 'outline' : 'ghost'} size={alPie ? 'default' : 'sm'} className="text-destructive" />}
            titulo={`Dar de baja «${l.nombre}»`}
            descripcion="Se conserva con su historial y puede reactivarse. Solo es posible si no contiene nada activo."
            confirmar="Dar de baja"
            peligroso
            alConfirmar={() => accion(baja.mutate, l, `«${l.nombre}» dad${NIVELES[l.nivel].genero} de baja.`)}
          >
            Dar de baja
          </Confirmacion>
        )}
      </>
    ) : null

  /** En la vista gráfica va en el panel, bajo la lista; en las tarjetas, sobre ellas. */
  const filtroBajas = (clase = '') => (
    <Label className={`flex w-fit items-center gap-2 font-normal ${clase}`}>
      <Checkbox checked={bajas} onCheckedChange={(v) => setBajas(!!v)} />
      Mostrar dados de baja
    </Label>
  )

  const grafica = padre?.nivel === 'edificio' || padre?.nivel === 'piso'
  // En la barra de la vista gráfica los botones son del tamaño de los de las topologías.
  const tamano = grafica ? 'sm' : 'default'
  const botonVolver = padre && (
    <Button variant="outline" size={tamano} nativeButton={false} render={<Link to={volver} />}>
      <ArrowLeft /> {VOLVER[padre.nivel]}
    </Button>
  )
  const botones = (
    <>
      {padre?.nivel === 'piso' && (
        <Button variant="outline" size={tamano} nativeButton={false} render={<Link to={`/infraestructura/piso/${padre.id}/plano`} />}>
          <IconoPlano /> Ver plano
        </Button>
      )}
      {padre?.nivel === 'piso' && actual.data?.puede_gestionar && !actual.data.dado_de_baja && (
        <Button variant="outline" size={tamano} onClick={() => setTraslado(true)}>
          <Copy /> Copiar o trasladar
        </Button>
      )}
      {padre?.nivel === 'edificio' && tienePermiso('planos.gestionar') && !actual.data?.dado_de_baja && !!lista.data?.length && (
        <Button variant="outline" size={tamano} onClick={() => setGenerar(true)}>
          <WandSparkles /> Generar planos
        </Button>
      )}
      {puedeCrear && (
        <Button size={tamano} onClick={() => setDialogo({ abierto: true, lugar: null })}>
          Registrar {singular}
        </Button>
      )}
    </>
  )

  // Al pie del panel, como en el ambiente: arriba se confundía con «Ver plano». La sede y el edificio se editan en su tarjeta.
  const editarPiso = actual.data?.puede_gestionar && (
    <Button variant="outline" onClick={() => setDialogo({ abierto: true, lugar: actual.data! })}>
      <Pencil /> Editar piso
    </Button>
  )

  // El nombre ya está en el panel de la derecha.
  const barra = (
    <>
      <h2 className="sr-only">{actual.data?.nombre}</h2>
      {botonVolver}
      {actual.data?.dado_de_baja && <Badge variant="outline">Dado de baja</Badge>}
      <div className="ml-auto flex flex-wrap gap-2">{botones}</div>
    </>
  )

  return (
    <>
      {!grafica && (
        <>
          {botonVolver && <div className="mb-3">{botonVolver}</div>}
          <EncabezadoPagina
            titulo={
              actual.data ? (
                <span className="flex items-center gap-2">
                  {actual.data.nombre}
                  {actual.data.dado_de_baja && <Badge variant="outline">Dado de baja</Badge>}
                </span>
              ) : padre ? (
                '…'
              ) : (
                'Sedes y ambientes'
              )
            }
            descripcion={padre ? 'Presione un edificio para ver sus pisos.' : 'Presione la sede donde está el edificio que busca.'}
          >
            {botones}
          </EncabezadoPagina>
        </>
      )}

      {!grafica && filtroBajas('mb-3')}

      {padre?.nivel === 'edificio' ? (
        <EdificioGrafico edificioId={padre.id} barra={barra} lugares={lista.data ?? []} acciones={acciones} filtroBajas={filtroBajas()} />
      ) : padre?.nivel === 'piso' ? (
        <PisoGrafico pisoId={padre.id} barra={barra} editar={editarPiso} lugares={lista.data ?? []} acciones={acciones} filtroBajas={filtroBajas()} />
      ) : (
        <>
          {lista.isPending && <p className="py-10 text-center text-sm text-muted-foreground">Cargando…</p>}
          {lista.isError && <p className="py-10 text-center text-sm text-destructive">No se pudo cargar la lista.</p>}
          {lista.data?.length === 0 && (
            <div className="grid justify-items-center gap-3 rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground">
              Aún no hay {plural.toLowerCase()} registrad{genero}s.
              {puedeCrear && (
                <Button onClick={() => setDialogo({ abierto: true, lugar: null })}>
                  Registrar {singular}
                </Button>
              )}
            </div>
          )}
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {lista.data?.map((l) => (
              <TarjetaLugar key={`${l.nivel}-${l.id}`} lugar={l} acciones={acciones(l)} />
            ))}
          </div>
        </>
      )}

      <DialogoLugar
        nivel={dialogo.lugar?.nivel ?? nivelHijo}
        padre={padre}
        lugar={dialogo.lugar}
        abierto={dialogo.abierto}
        alCambiarAbierto={(abierto) => setDialogo((d) => ({ ...d, abierto }))}
      />
      {generar && padre?.nivel === 'edificio' && (
        <Suspense>
          <DialogoGenerarEdificio edificioId={padre.id} abierto alCerrar={() => setGenerar(false)} />
        </Suspense>
      )}
      {padre?.nivel === 'piso' && actual.data && <DialogoTrasladoPiso piso={actual.data} abierto={traslado} alCambiarAbierto={setTraslado} />}
    </>
  )
}
