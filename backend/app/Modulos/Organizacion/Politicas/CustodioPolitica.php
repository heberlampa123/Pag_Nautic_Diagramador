<?php

namespace App\Modulos\Organizacion\Politicas;

/**
 * Los custodios son datos personales: solo los ve quien los gestiona o los asigna a dispositivos.
 */
class CustodioPolitica extends OrganizacionPolitica
{
    protected const VEN = ['organizacion.gestionar', 'dispositivos.gestionar', 'dispositivos.operar'];
}
