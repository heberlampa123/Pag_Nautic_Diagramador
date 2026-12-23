import { useRef, useState } from 'react'
import { Download, FileSpreadsheet, LoaderCircle, MapPin, MapPinOff, Server, Upload, type LucideIcon } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { cn } from '@/lib/utils'
import { descargarPlantilla } from '../api'

const NOTAS: { icono: LucideIcon; titulo: string; texto: string }[] = [
  { icono: Server, titulo: 'Una fila por equipo', texto: 'Hoja «Dispositivos». Las columnas con * son obligatorias.' },
  { icono: MapPin, titulo: 'Ubicación completa', texto: 'Sede / Edificio / Piso / Ambiente. Si el lugar es nuevo, agréguelo en la hoja «Estructura».' },
  { icono: MapPinOff, titulo: '¿Aún sin lugar?', texto: 'Deje la ubicación vacía: queda en almacén y lo coloca después en la Topología física.' },
]

interface Props {
  revisando: boolean
  error: string | null
  alElegir: (archivo: File) => void
}

export function PasoArchivo({ revisando, error, alElegir }: Props) {
  const entrada = useRef<HTMLInputElement>(null)
  const [encima, setEncima] = useState(false)

  function recibir(archivos: FileList | null) {
    const archivo = archivos?.[0]
    if (archivo && !revisando) alElegir(archivo)
  }

  return (
    <div className="grid items-stretch gap-4 lg:grid-cols-2">
      <section className="flex flex-col rounded-xl border bg-card p-5 shadow-xs">
        <h3 className="font-semibold">Llene la plantilla</h3>
        <p className="mt-1 text-sm text-muted-foreground">Trae listas para elegir y una hoja con un ejemplo lleno.</p>
        <ul className="my-5 grid gap-4">
          {NOTAS.map(({ icono: Icono, titulo, texto }) => (
            <li key={titulo} className="flex gap-3">
              <span className="flex size-9 shrink-0 items-center justify-center rounded-lg border bg-muted/50">
                <Icono className="size-5 text-primary" aria-hidden />
              </span>
              <div className="text-sm">
                <p className="font-medium">{titulo}</p>
                <p className="text-muted-foreground">{texto}</p>
              </div>
            </li>
          ))}
        </ul>
        <Button variant="outline" className="mt-auto w-fit" onClick={() => descargarPlantilla().catch((e) => toast.error(mensajeError(e)))}>
          <Download /> Descargar plantilla
        </Button>
      </section>

      <section className="flex flex-col rounded-xl border bg-card p-5 shadow-xs">
        <h3 className="font-semibold">Suba el archivo</h3>
        <p className="mt-1 text-sm text-muted-foreground">Primero se revisa: no se guarda nada hasta que usted confirme.</p>
        <input
          ref={entrada}
          type="file"
          accept=".xlsx,.csv"
          className="hidden"
          onChange={(e) => {
            recibir(e.target.files)
            // Para poder elegir otra vez el mismo archivo ya corregido.
            e.target.value = ''
          }}
        />
        <button
          type="button"
          disabled={revisando}
          onClick={() => entrada.current?.click()}
          onDragOver={(e) => {
            e.preventDefault()
            setEncima(true)
          }}
          onDragLeave={() => setEncima(false)}
          onDrop={(e) => {
            e.preventDefault()
            setEncima(false)
            recibir(e.dataTransfer.files)
          }}
          className={cn(
            'mt-5 flex min-h-52 flex-1 cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed p-6 text-center outline-none transition-colors hover:border-primary/60 hover:bg-primary/5 focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-progress *:pointer-events-none',
            encima && 'border-primary bg-primary/10',
          )}
        >
          {revisando ? (
            <LoaderCircle className="size-9 animate-spin text-primary" aria-hidden />
          ) : encima ? (
            <Upload className="size-9 text-primary" aria-hidden />
          ) : (
            <FileSpreadsheet className="size-9 text-primary" aria-hidden />
          )}
          <span className="font-medium">{revisando ? 'Revisando el archivo…' : encima ? 'Suéltelo aquí' : 'Arrastre el archivo o presione para elegirlo'}</span>
          <span className="text-xs text-muted-foreground">Excel (.xlsx) o CSV · hasta 2 MB y 2000 filas</span>
        </button>
        {error && (
          <p role="alert" className="mt-3 text-sm text-destructive">
            {error}
          </p>
        )}
      </section>
    </div>
  )
}
