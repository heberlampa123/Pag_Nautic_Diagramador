import type { CodigoPermiso } from '@/funcionalidades/seguridad/tipos'

/** Los custodios son datos personales: los ve quien los gestiona o los asigna a equipos (CustodioPolitica). */
export const VEN_CUSTODIOS: CodigoPermiso[] = ['organizacion.gestionar', 'dispositivos.gestionar', 'dispositivos.operar']
