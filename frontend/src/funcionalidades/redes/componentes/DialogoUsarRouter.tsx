import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { nombreVlan } from '@/funcionalidades/vlans/tipos'
import { useRoutersDestino, useUsarEnRouter } from '../hooks'
import type { PropuestaRed, RedPlan } from '../tipos'

interface Props {
  abierto: boolean
  red: RedPlan
  alCerrar: () => void
}

/** Configura la red en un router sin salir de «Redes IP». */
export function DialogoUsarRouter({ abierto, red, alCerrar }: Props) {
  return (
    <DialogoFormulario abierto={abierto && !!red.propuesta} alCerrar={alCerrar}>
      {red.propuesta && <Campos red={red} propuesta={red.propuesta} alCerrar={alCerrar} />}
    </DialogoFormulario>
  )
}

function Campos({ red, propuesta: p, alCerrar }: Omit<Props, 'abierto'> & { propuesta: PropuestaRed }) {
  const { data: routers, isError } = useRoutersDestino(red.id)
  const usar = useUsarEnRouter()
  const [elegido, setElegido] = useState<string | null>(null)
  const vlan = red.vlan && red.vlan.numero !== 1 ? red.vlan : null
  const opciones = routers?.filter((r) => !r.ya_la_usa) ?? []
  const router = opciones.find((r) => String(r.id) === elegido)
  const sinLocal = !!vlan && !!router && !router.configurado
  const otros = red.routers.filter((r) => r.id !== router?.id).map((r) => r.nombre)

  return (
    <Formulario
      id="form-usar-router"
      titulo="Usar en un router"
      descripcion={`El router entrega las IP de ${red.red} a los equipos conectados a él${vlan ? ` en la ${nombreVlan(vlan)}` : ''}.`}
      enviar="Usar en este router"
      deshabilitado={usar.isPending || !router || sinLocal}
      error={isError ? 'No se pudieron cargar los routers.' : usar.error && mensajeError(usar.error)}
      alCerrar={alCerrar}
      alEnviar={() =>
        router &&
        usar.mutate(
          { redId: red.id, dispositivoId: router.id },
          {
            onSuccess: () => {
              toast.success(`${router.nombre} usa la red ${red.red}.`)
              alCerrar()
            },
          },
        )
      }
    >
      {routers && opciones.length === 0 ? (
        <p className="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">
          {routers.length ? 'Los routers que puede configurar ya usan esta red.' : 'No hay routers ubicados que pueda configurar. Ubique uno en un ambiente primero.'}
        </p>
      ) : (
        <CampoSeleccion
          id="router"
          etiqueta="Router"
          marcador={routers ? 'Elija el router…' : 'Cargando…'}
          deshabilitado={!routers}
          items={opciones.map((r) => ({ value: String(r.id), label: `${r.nombre} · ${r.actual ?? (vlan ? 'sin red en esta VLAN' : 'sin red')}` }))}
          valor={elegido}
          alCambiar={(v) => {
            usar.reset()
            setElegido(v)
          }}
        />
      )}
      {router && !sinLocal && (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-xl border bg-card p-3 text-sm [&>dd]:text-right [&>dd]:font-mono [&>dt]:text-muted-foreground">
          <dt>IP del router</dt>
          <dd>
            {p.ip_lan}/{p.prefijo_lan}
          </dd>
          <dt>Entrega por DHCP</dt>
          <dd>
            {p.dhcp_inicio} – {p.dhcp_fin}
          </dd>
        </dl>
      )}
      {sinLocal && <Aviso>{router.nombre} todavía no tiene red local. Póngale primero una red sin VLAN.</Aviso>}
      {router?.actual && !sinLocal && (
        <Aviso>
          Reemplaza la red {router.actual} que tiene ahora
          {router.equipos > 0 && `: ${router.equipos === 1 ? '1 equipo recibirá otra IP simulada' : `${router.equipos} equipos recibirán otra IP simulada`}`}. Las IP anotadas a mano no cambian: revíselas después.
        </Aviso>
      )}
      {router && otros.length > 0 && <Aviso>Esta red ya la usa {otros.join(', ')}. Lo normal es una red distinta por router.</Aviso>}
    </Formulario>
  )
}

function Aviso({ children }: { children: React.ReactNode }) {
  return <p className="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm">{children}</p>
}
