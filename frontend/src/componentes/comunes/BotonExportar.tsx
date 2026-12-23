import { useState } from 'react'
import { ChevronDown, Download, FileDown, FileSpreadsheet, FileText, Printer, type LucideIcon } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/componentes/ui/dropdown-menu'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { exportar, imprimir, PestanaBloqueada, type Formato } from '@/lib/descargas'

const FORMATOS: { formato: Formato; texto: string; icono: LucideIcon }[] = [
  { formato: 'xlsx', texto: 'Excel', icono: FileSpreadsheet },
  { formato: 'csv', texto: 'CSV', icono: FileText },
  { formato: 'pdf', texto: 'PDF', icono: FileDown },
  { formato: 'html', texto: 'Imprimir', icono: Printer },
]

/** Exporta lo que muestra la pantalla, con los mismos filtros (RF-30). */
export function BotonExportar({ url, filtros }: { url: string; filtros: object }) {
  const [ocupado, setOcupado] = useState(false)
  const pedir = (formato: Formato) => {
    setOcupado(true)
    const pedido = formato === 'html' ? imprimir(url, filtros) : exportar(url, filtros, formato)
    pedido
      .catch((e) => toast.error(e instanceof PestanaBloqueada ? e.message : mensajeError(e)))
      .finally(() => setOcupado(false))
  }
  return (
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button variant="outline" disabled={ocupado} />}>
        <Download /> {ocupado ? 'Preparando…' : 'Exportar'} <ChevronDown className="text-muted-foreground" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-44">
        {FORMATOS.map(({ formato, texto, icono: Icono }) => (
          <DropdownMenuItem key={formato} onClick={() => pedir(formato)}>
            <Icono /> {texto}
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  )
}
