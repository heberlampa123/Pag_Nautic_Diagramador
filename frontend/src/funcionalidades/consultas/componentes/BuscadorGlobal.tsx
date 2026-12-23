import { useRef, useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { MapPin, Search } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { Input } from '@/componentes/ui/input'
import { iconoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { GENERAL, useAtajos } from '@/hooks/useAtajos'
import { useDiferido } from '@/hooks/useDiferido'
import { buscarGlobal } from '../api'

/**
 * Búsqueda global de la cabecera (RF-26): dispositivos por nombre, código, serie, MAC o custodio, y ambientes.
 * Enter abre el inventario con el texto buscado.
 */
export function BuscadorGlobal() {
  const navegar = useNavigate()
  const { abrir } = useFicha()
  const [texto, setTexto] = useState('')
  const [abierto, setAbierto] = useState(false)
  const campo = useRef<HTMLInputElement>(null)
  useAtajos(GENERAL, [{ teclas: 'Ctrl+K', texto: 'Buscar dispositivo o ambiente', accion: () => campo.current?.select(), enCampos: true }])
  const buscado = useDiferido(texto.trim(), 300)
  const { data, isFetching } = useQuery({
    queryKey: ['busqueda', buscado],
    queryFn: () => buscarGlobal(buscado),
    enabled: buscado.length >= 2,
    placeholderData: keepPreviousData,
  })

  function ir(ruta: string) {
    setAbierto(false)
    setTexto('')
    navegar(ruta)
  }

  /** La ficha se abre sobre la pantalla actual. */
  function verFicha(id: number) {
    setAbierto(false)
    setTexto('')
    abrir(id)
  }

  const vacio = data && data.dispositivos.length === 0 && data.ambientes.length === 0

  return (
    <div
      className="relative w-full max-w-sm"
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget)) setAbierto(false)
      }}
    >
      <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
      <Input
        ref={campo}
        type="search"
        className="pl-8"
        title="Ctrl+K"
        placeholder="Buscar dispositivo o ambiente"
        aria-label="Buscar dispositivo o ambiente"
        value={texto}
        onFocus={() => setAbierto(true)}
        onChange={(e) => {
          setTexto(e.target.value)
          setAbierto(true)
        }}
        onKeyDown={(e) => {
          if (e.key === 'Escape') setAbierto(false)
          if (e.key === 'Enter' && texto.trim()) ir(`/dispositivos?buscar=${encodeURIComponent(texto.trim())}`)
        }}
      />
      {!texto && (
        <kbd className="pointer-events-none absolute top-1/2 right-2 hidden -translate-y-1/2 rounded border bg-muted px-1 font-mono text-[10px] text-muted-foreground lg:block" aria-hidden>
          Ctrl K
        </kbd>
      )}
      {abierto && buscado.length >= 2 && data && (
        <div className="absolute top-full right-0 left-0 z-50 mt-1 max-h-96 overflow-y-auto rounded-lg border bg-popover p-1 text-sm shadow-md">
          {vacio && <p className="px-2 py-1.5 text-muted-foreground">{isFetching ? 'Buscando…' : 'Sin resultados.'}</p>}
          {data.dispositivos.length > 0 && <p className="px-2 py-1 text-xs font-medium text-muted-foreground">Dispositivos</p>}
          {data.dispositivos.map((d) => {
            const Icono = iconoDeTipo(d.icono)
            return (
              <button key={`d${d.id}`} type="button" className="flex w-full items-start gap-2 rounded-md px-2 py-1.5 text-left hover:bg-accent" onClick={() => verFicha(d.id)}>
                <Icono className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                <span className="min-w-0">
                  <span className="block truncate font-medium">{d.nombre}</span>
                  <span className="block truncate text-xs text-muted-foreground">
                    {d.codigo_interno}
                    {d.codigo_patrimonial ? ` · ${d.codigo_patrimonial}` : ''} · {d.ubicacion}
                  </span>
                </span>
              </button>
            )
          })}
          {data.ambientes.length > 0 && <p className="px-2 py-1 text-xs font-medium text-muted-foreground">Ambientes</p>}
          {data.ambientes.map((a) => (
            <button
              key={`a${a.id}`}
              type="button"
              className="flex w-full items-start gap-2 rounded-md px-2 py-1.5 text-left hover:bg-accent"
              onClick={() => ir(`/dispositivos?ambiente_id=${a.id}&ambiente=${encodeURIComponent(a.ubicacion)}`)}
            >
              <MapPin className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
              <span className="min-w-0">
                <span className="block truncate font-medium">{a.nombre}</span>
                <span className="block truncate text-xs text-muted-foreground">
                  {a.ubicacion} · {a.dispositivos} dispositivos
                </span>
              </span>
            </button>
          ))}
          {data.dispositivos.length > 0 && (
            <button type="button" className="w-full rounded-md px-2 py-1.5 text-left text-primary hover:bg-accent" onClick={() => ir(`/dispositivos?buscar=${encodeURIComponent(buscado)}`)}>
              Ver todos en el inventario
            </button>
          )}
        </div>
      )}
    </div>
  )
}
