import { Network } from 'lucide-react'
import { CabeceraFicha, GrupoDatos } from '@/componentes/comunes/Ficha'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { EtiquetaOrigen } from '@/funcionalidades/redes/componentes/EtiquetaOrigen'
import type { RedUsada } from '../tipos'

/** Una red y quién usa cada dirección. */
export function VentanaRed({ red, alCerrar }: { red: RedUsada; alCerrar: () => void }) {
  const { fichaId } = useFicha()
  return (
    <VentanaFicha
      titulo={`Red ${red.red}`}
      abierta={!fichaId}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          icono={Network}
          tono={tonoDeTipo('router')}
          titulo={red.red}
          subtitulo={[red.vlan && `VLAN ${red.vlan.numero} ${red.vlan.nombre}`, red.router.nombre].filter(Boolean).join(' · ')}
          pestanas={[{ id: 'direcciones', texto: 'Direcciones usadas', icono: Network, cuenta: String(red.usadas) }]}
          pestana="direcciones"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
        />
      }
    >
      <div className="grid gap-3">
        <GrupoDatos
          ancho
          titulo="Red"
          datos={[
            ['Puerta de enlace', red.puerta_enlace],
            ['Rango DHCP', red.dhcp ? `${red.dhcp.inicio} – ${red.dhcp.fin}` : 'Sin DHCP'],
            ['Direcciones', red.capacidad.toLocaleString('es-BO')],
            ['Libres', (red.capacidad - red.usadas).toLocaleString('es-BO')],
          ]}
        />
        <div>
          <ListaFicha vacio="Sin direcciones usadas." mostrados={red.direcciones.length}>
            {red.direcciones.map(({ dispositivo, ...d }) => (
              <FilaFicha
                key={d.ip}
                icono={Network}
                tono={tonoDeTipo(d.origen === 'router' ? 'router' : 'generico')}
                nombre={d.ip}
                detalle={dispositivo?.nombre ?? d.motivo}
                estado={<EtiquetaOrigen origen={d.origen} />}
                enlace={
                  dispositivo
                    ? (className, contenido) => (
                        <EnlaceFicha id={dispositivo.id} className={className}>
                          {contenido}
                        </EnlaceFicha>
                      )
                    : undefined
                }
              />
            ))}
          </ListaFicha>
        </div>
      </div>
    </VentanaFicha>
  )
}
