import { contar } from '@/lib/textos'
import { useMemo, useState, type ReactNode } from 'react'
import { Building2, DoorOpen, Map as IconoPlano, Network } from 'lucide-react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { dos, sigla, siglaPiso } from '@/lib/siglas'
import { TarjetaCambio } from '@/componentes/comunes/Ficha'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { Entrada, Lecturas, MarcoPanel, PiePanel, Pista, Placa, Seccion, VolverPanel } from '@/componentes/comunes/PanelLateral'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { VistaEdificio2D } from '@/funcionalidades/mapa/componentes/VistaEdificio2D'
import { construirEscena } from '@/funcionalidades/mapa/escena'
import { useMapa } from '@/funcionalidades/mapa/hooks'
import { usePaleta } from '@/funcionalidades/mapa/vista'
import { VisorPlano } from '@/funcionalidades/planos/componentes/VisorPlano'
import { usePlano } from '@/funcionalidades/planos/hooks'
import type { DispositivoPlano } from '@/funcionalidades/planos/tipos'
import type { Lugar } from '../tipos'

/** Botones Editar, Dar de baja o Reactivar de un lugar (los mismos de las tarjetas). `alPie`: con borde, para `PiePanel`. */
type Acciones = (lugar: Lugar, alPie?: boolean) => ReactNode

interface PropsVista {
  /** Botones de la barra de arriba. */
  barra: ReactNode
  lugares: Lugar[]
  acciones: Acciones
  /** Casilla «Mostrar dados de baja», bajo la lista del panel. */
  filtroBajas: ReactNode
}

/** Lugares dados de baja (con «Mostrar dados de baja»), para reactivarlos. */
function DadosDeBaja({ lugares, acciones }: { lugares: Lugar[]; acciones: Acciones }) {
  const bajas = lugares.filter((l) => l.dado_de_baja)
  if (!bajas.length) return null
  return (
    <Seccion titulo="Dados de baja" cuenta={bajas.length}>
      <div className="grid gap-1">
        {bajas.map((l) => (
          <div key={l.id} className="flex items-center gap-2 text-sm text-muted-foreground">
            <span className="min-w-0 flex-1 truncate">{l.nombre}</span>
            {acciones(l)}
          </div>
        ))}
      </div>
    </Seccion>
  )
}

/** Equipos del ambiente; lo montado en un rack se cuenta en su fila. Presionar uno abre sus detalles. */
function EquiposAmbiente({ equipos, total }: { equipos: DispositivoPlano[]; total: number }) {
  return (
    <Seccion titulo="Equipos" cuenta={total}>
      <ListaFicha vacio="Este ambiente aún no tiene equipos." mostrados={equipos.length}>
        {equipos.map((d) => (
          <FilaFicha
            key={d.id}
            icono={iconoDeTipo(d.tipo.icono)}
            tono={tonoDeTipo(d.tipo.icono)}
            nombre={d.nombre}
            detalle={d.montados_count ? `${d.tipo.nombre} · ${contar(d.montados_count, 'equipo montado', 'equipos montados')}` : d.tipo.nombre}
            enlace={(className, contenido) => (
              <EnlaceFicha id={d.id} className={className}>
                {contenido}
              </EnlaceFicha>
            )}
          />
        ))}
      </ListaFicha>
    </Seccion>
  )
}

export function EdificioGrafico({ edificioId, barra, lugares, acciones, filtroBajas }: PropsVista & { edificioId: number }) {
  const navegar = useNavigate()
  const { data: mapa, isPending } = useMapa(edificioId)
  const escena = useMemo(() => (mapa ? construirEscena(mapa) : null), [mapa])
  const [elegido, setElegido] = useState<number | null>(null)
  const paleta = usePaleta()
  const abrir = (id: number) => navegar(`/infraestructura/piso/${id}`)

  const piso = mapa?.pisos.find((p) => p.id === elegido)
  const lugar = lugares.find((l) => l.id === elegido)
  const ambientesDe = (id: number) => mapa?.pisos.find((p) => p.id === id)?.ambientes ?? []
  const equipos = (id: number) => ambientesDe(id).reduce((s, a) => s + (a.resumen?.equipos ?? 0), 0)
  const ambientes = (id: number) => ambientesDe(id).filter((a) => !a.es_area_comun).length

  const panel = !mapa ? null : piso ? (
    <div className="flex min-h-full flex-col gap-4">
      <Placa sigla={siglaPiso(piso.nivel)} tipo="Piso" nombre={piso.nombre} detalle={`Nivel ${piso.nivel}`} />
      <Lecturas
        items={[
          { etiqueta: 'Ambientes', valor: ambientes(piso.id) },
          { etiqueta: 'Equipos', valor: equipos(piso.id) },
        ]}
      />
      <div className="grid grid-cols-2 gap-2">
        <Button onClick={() => abrir(piso.id)}>
          <DoorOpen /> Abrir piso
        </Button>
        <Button variant="outline" nativeButton={false} render={<Link to={`/infraestructura/piso/${piso.id}/plano`} />}>
          <IconoPlano /> Ver plano
        </Button>
      </div>
      <Seccion titulo="Ambientes" cuenta={ambientes(piso.id)}>
        <div>
          {piso.ambientes
            .filter((a) => !a.es_area_comun)
            .map((a, i) => (
              <Entrada
                key={a.id}
                indice={dos(i + 1)}
                nombre={a.nombre}
                detalle={a.tipo}
                equipos={a.resumen?.equipos ?? null}
                alerta={!!a.resumen?.alertas}
                onClick={() => navegar(`/infraestructura/piso/${piso.id}?ambiente=${a.id}`)}
              />
            ))}
          {ambientes(piso.id) === 0 && <p className="text-sm text-muted-foreground">El piso aún no tiene ambientes.</p>}
        </div>
      </Seccion>
      {lugar?.puede_gestionar && <PiePanel>{acciones(lugar, true)}</PiePanel>}
    </div>
  ) : (
    <div className="grid gap-4">
      <Placa sigla={sigla(mapa.edificio.nombre)} tipo="Edificio" nombre={mapa.edificio.nombre} detalle={mapa.edificio.sede.nombre} />
      <Lecturas
        items={[
          { etiqueta: 'Pisos', valor: mapa.totales.pisos },
          { etiqueta: 'Ambientes', valor: mapa.totales.ambientes },
        ]}
      />
      <Seccion titulo="Pisos" cuenta={mapa.pisos.length}>
        <div>
          {[...mapa.pisos].reverse().map((p) => (
            <Entrada
              key={p.id}
              indice={siglaPiso(p.nivel)}
              nombre={p.nombre}
              detalle={contar(ambientes(p.id), 'ambiente', 'ambientes')}
              equipos={equipos(p.id)}
              alerta={p.ambientes.some((a) => !!a.resumen?.alertas)}
              onClick={() => setElegido(p.id)}
              alAbrir={() => abrir(p.id)}
            />
          ))}
        </div>
      </Seccion>
      {filtroBajas}
      <DadosDeBaja lugares={lugares} acciones={acciones} />
      <Pista>«Abrir» entra al piso. Un clic en el piso muestra sus datos y deja editarlo; un clic fuera del edificio vuelve aquí.</Pista>
    </div>
  )

  return (
    <MarcoPanel barra={barra} panel={panel} fondo={paleta.fondo}>
      {isPending || !escena || !mapa ? (
        <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
      ) : mapa.pisos.length === 0 ? (
        <p className="p-4 text-sm text-muted-foreground">El edificio aún no tiene pisos: regístrelos con «Registrar piso».</p>
      ) : (
        <div className="size-full p-3">
          <VistaEdificio2D
            escena={escena}
            nombre={`${mapa.edificio.sede.nombre} · ${mapa.edificio.nombre}`}
            seleccion={elegido}
            resaltado={null}
            alSeleccionar={setElegido}
            alAbrir={abrir}
          />
        </div>
      )}
    </MarcoPanel>
  )
}

export function PisoGrafico({
  pisoId,
  barra,
  editar,
  lugares,
  acciones,
  filtroBajas,
}: PropsVista & {
  pisoId: number
  /** Botón «Editar piso», si puede. */
  editar: ReactNode
}) {
  const { data: plano } = usePlano(pisoId)
  // `?ambiente=`: el que se eligió en el panel del edificio.
  const [parametros] = useSearchParams()
  const [elegido, setElegido] = useState<number | null>(Number(parametros.get('ambiente')) || null)
  const conteo = (id: number) => plano?.ambientes.find((a) => a.id === id)?.dispositivos_count ?? null
  const equiposDe = (id: number) =>
    (plano?.dispositivos ?? []).filter((d) => d.ambiente_id === id).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { numeric: true }))
  const activos = lugares.filter((l) => !l.dado_de_baja)
  const ambiente = activos.find((l) => l.id === elegido)

  const panel = ambiente ? (
    <div className="flex min-h-full flex-col gap-4">
      <VolverPanel texto="Volver al piso" onClick={() => setElegido(null)} />
      <Placa
        sigla={ambiente.codigo ?? sigla(ambiente.nombre)}
        tipo="Ambiente"
        nombre={ambiente.nombre}
        detalle={ambiente.es_area_comun ? 'Pasillos y espacios del piso' : ambiente.tipo?.nombre}
        extra={ambiente.es_tecnico_principal && <Badge className="mt-1">Técnico principal</Badge>}
      />
      {ambiente.unidad && <TarjetaCambio compacta icono={Building2} etiqueta="Unidad responsable" valor={ambiente.unidad.nombre} />}
      <div className="flex gap-2 *:flex-1">
        {!ambiente.es_area_comun && (
          <Button variant="outline" nativeButton={false} render={<Link to={`/infraestructura/piso/${pisoId}/plano?ambiente=${ambiente.id}`} />}>
            <IconoPlano /> Ver en el plano
          </Button>
        )}
        {plano && (
          <Button variant="outline" nativeButton={false} render={<Link to={`/topologia-fisica/${plano.piso.edificio.id}?piso=${pisoId}`} />}>
            <Network /> Topología
          </Button>
        )}
      </div>
      {plano && <EquiposAmbiente equipos={equiposDe(ambiente.id)} total={conteo(ambiente.id) ?? equiposDe(ambiente.id).length} />}
      {ambiente.puede_gestionar && !ambiente.es_area_comun && <PiePanel>{acciones(ambiente, true)}</PiePanel>}
    </div>
  ) : (
    <div className="flex min-h-full flex-col gap-4">
      {plano && (
        <Placa
          sigla={siglaPiso(plano.piso.nivel)}
          tipo="Piso"
          nombre={plano.piso.nombre}
          detalle={`${plano.piso.edificio.nombre} · Nivel ${plano.piso.nivel}`}
        />
      )}
      <Seccion titulo="Ambientes" cuenta={activos.filter((l) => !l.es_area_comun).length}>
        <div>
          {activos.map((l, i) => (
            <Entrada
              key={l.id}
              indice={dos(i + 1)}
              nombre={l.nombre}
              detalle={l.es_area_comun ? 'Pasillos y espacios del piso' : l.tipo?.nombre}
              equipos={conteo(l.id)}
              onClick={() => setElegido(l.id)}
            />
          ))}
        </div>
      </Seccion>
      {filtroBajas}
      <DadosDeBaja lugares={lugares} acciones={acciones} />
      <Pista>Clic en un ambiente del plano o de la lista: sus datos y acciones. Para moverlos, cambiar su tamaño o generar el plano, «Ver plano».</Pista>
      {editar && <PiePanel>{editar}</PiePanel>}
    </div>
  )

  return (
    <MarcoPanel barra={barra} panel={panel}>
      {plano && plano.ambientes.length === 0 && (
        <p className="absolute top-3 left-3 z-10 text-sm text-muted-foreground">El piso aún no tiene ambientes: regístrelos con «Registrar ambiente».</p>
      )}
      <VisorPlano
        pisoId={pisoId}
        ambienteElegido={elegido}
        alElegirAmbiente={setElegido}
        // Un clic en un equipo elige su ambiente.
        alElegirDispositivo={(d) => d && !d.en_area_comun && setElegido(d.ambiente_id)}
      />
    </MarcoPanel>
  )
}
