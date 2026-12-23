<?php

namespace Database\Seeders;

use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ServicioCicloVida;
use App\Modulos\Dispositivos\Servicios\ServicioDispositivos;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\CategoriaCable;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaFisica\Servicios\ServicioConexiones;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedIp;
use App\Modulos\TopologiaLogica\Servicios\ServicioWifi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Topología de ejemplo, lo más cercana a una red real, en el «Edificio Tecnológico - Torre A».
 *
 * Cableado estructurado: cada equipo va por cable horizontal al patch panel del rack de su piso; el patch panel,
 * con un patch cord, al switch de acceso (las rosetas quedan para una versión posterior). Los switches de acceso suben por
 * fibra (ODF → troncal → ODF) al switch núcleo del Centro de Procesamiento de Datos (CPD), donde están el router
 * de borde con salida a internet y DHCP, los servidores y el NAS. Wi-Fi con access points PoE en cada piso.
 *
 * Pasa por los mismos servicios que la interfaz (registro, ubicación, montaje, conexión y Wi-Fi), así respeta sus
 * reglas. Solo se ejecuta si el edificio existe y no tiene equipos:
 *   php artisan db:seed --class=TopologiaTorreASeeder
 */
class TopologiaTorreASeeder extends Seeder
{
    public const EDIFICIO = 'Edificio Tecnológico - Torre A';

    /** Red LAN del router de borde (/22: 1022 direcciones). */
    private const RED = ['ip' => '172.16.0.1', 'prefijo' => 22, 'inicio' => '172.16.1.1', 'fin' => '172.16.3.200', 'dns' => '172.16.0.10'];

    /** Tamaño del ícono en el plano (igual que en el frontend), para que no se salga de su ambiente. */
    private const ICONO = ['ancho' => 64, 'alto' => 58];

    private const PC_LAB = ['procesador' => 'Intel Core i5-10500', 'memoria_ram_gb' => 8, 'almacenamiento_gb' => 256, 'sistema_operativo' => 'Windows 11 Education'];

    private const PC_OFICINA = ['procesador' => 'Intel Core i5-10500', 'memoria_ram_gb' => 16, 'almacenamiento_gb' => 512, 'sistema_operativo' => 'Windows 11 Pro'];

    private const PC_DESARROLLO = ['procesador' => 'Intel Core i7-10700', 'memoria_ram_gb' => 32, 'almacenamiento_gb' => 1024, 'sistema_operativo' => 'Ubuntu 24.04 LTS'];

    private const LAPTOP = ['procesador' => 'AMD Ryzen 5 5625U', 'memoria_ram_gb' => 16, 'almacenamiento_gb' => 512, 'sistema_operativo' => 'Windows 11 Pro'];

    private const SERVIDOR = ['procesador' => '2x Intel Xeon Silver 4214R', 'memoria_ram_gb' => 128, 'almacenamiento_gb' => 4800, 'sistema_operativo' => 'VMware ESXi 8.0'];

    /** Prefijos de número de serie y de MAC (OUI real del fabricante). */
    private const FABRICANTES = [
        'HP' => ['CZC', '3C:52:82'], 'Cisco' => ['FOC', '00:1B:54'], 'Dell' => ['SVC', '24:6E:96'],
        'Ubiquiti' => ['UBQ', '74:83:C2'], 'Lenovo' => ['PF', '8C:16:45'], 'Synology' => ['SYN', '00:11:32'],
        'Panduit' => ['PAN', null], 'Furukawa' => ['FUR', null], 'Genérico' => [null, null],
    ];

    private Usuario $autor;

    /** @var array<string, ModeloDispositivo> */
    private array $modelos = [];

    /** @var array<string, Ambiente> */
    private array $ambientes = [];

    private int $correlativo = 0;

    public function __construct(
        private ServicioDispositivos $dispositivos,
        private ServicioCicloVida $cicloVida,
        private ServicioConexiones $conexiones,
        private ServicioWifi $wifi,
    ) {}

    public function run(): void
    {
        $edificio = Edificio::where('nombre', self::EDIFICIO)->first();
        if (! $edificio) {
            $this->command?->warn('No existe el edificio «'.self::EDIFICIO.'».');

            return;
        }
        $conEquipos = Dispositivo::whereHas('ambiente.piso', fn ($q) => $q->where('edificio_id', $edificio->id))->exists();
        if ($conEquipos) {
            $this->command?->warn('El edificio ya tiene equipos: no se simula encima.');

            return;
        }

        $this->autor = Usuario::where('usuario', 'admin')->first()
            ?? Usuario::whereHas('asignacionesRol.rol', fn ($q) => $q->where('nombre', 'Administrador del sistema'))->firstOrFail();
        // La auditoría toma al usuario de la sesión.
        Auth::guard('web')->setUser($this->autor);

        DB::transaction(function () use ($edificio) {
            $this->cargarAmbientes($edificio);
            $this->cargarModelos();

            $cpd = $this->centroDeDatos();
            $pb = $this->plantaBaja($cpd);
            $p1 = $this->piso1($cpd);
            $this->wifiDelEdificio($pb, $p1);
        });

        // Concesiones DHCP de todos los equipos.
        app(ServicioRedIp::class)->calcular();
        $this->command?->info("Topología simulada: {$this->correlativo} equipos en «".self::EDIFICIO.'».');
    }

    /** Rack de 42 U con ODF, patch panel, router de borde, switch núcleo, servidores y NAS. */
    private function centroDeDatos(): array
    {
        $amb = $this->ambiente(1, 'Centro de Procesamiento de Datos');
        $rack = $this->equipo('Rack 42U', $amb, ['x' => 14, 'y' => 40], ['capacidad_rack_u' => 42]);
        $odf = $this->montado('Furukawa ODF 12 LC', $rack, 42);
        $pp = $this->montado('Panduit Cat6 24 puertos', $rack, 41);
        $router = $this->montado('Cisco ISR 4331', $rack, 39);
        $nucleo = $this->montado('Cisco Catalyst 9300-24T', $rack, 37);
        $srv1 = $this->montado('Dell PowerEdge R740', $rack, 30, self::SERVIDOR);
        $srv2 = $this->montado('Dell PowerEdge R740', $rack, 27, self::SERVIDOR);
        $nas = $this->montado('Synology RS1221+', $rack, 24);

        // Router → núcleo; WAN Gi0/0/0 queda para el enlace del proveedor de internet.
        $this->cable($router, 'Gi0/0/1', $nucleo, 'Gi1/0/1', 'parcheo', 1);
        $this->cable($srv1, 'eno1', $nucleo, 'Gi1/0/2', 'parcheo', 1);
        $this->cable($srv2, 'eno1', $nucleo, 'Gi1/0/3', 'parcheo', 1);
        $this->cable($nas, 'eth1', $nucleo, 'Gi1/0/4', 'parcheo', 1);
        $this->cable($srv1, 'idrac', $nucleo, 'Gi1/0/5', 'parcheo', 1);
        $this->cable($srv2, 'idrac', $nucleo, 'Gi1/0/6', 'parcheo', 1);

        ConfiguracionRouter::create([
            'dispositivo_id' => $router->id,
            'interfaz_wan_id' => $this->puerto($router, 'Gi0/0/0'),
            'ip_lan' => self::RED['ip'], 'prefijo_lan' => self::RED['prefijo'],
            'dhcp_activo' => true, 'dhcp_inicio' => self::RED['inicio'], 'dhcp_fin' => self::RED['fin'],
            'dns' => self::RED['dns'], 'salida_internet' => true,
        ]);
        $this->estatica($nucleo, '172.16.0.2');
        $this->estatica($srv1, '172.16.0.10');
        $this->estatica($srv2, '172.16.0.11');
        $this->estatica($nas, '172.16.0.12');

        // Puesto del operador del CPD, cableado al patch panel del mismo rack.
        $operador = $this->equipo('HP ProDesk 400 G7', $amb, ['x' => 150, 'y' => 70], self::PC_OFICINA);
        $this->punto($operador, 'eth0', $pp, 1, $nucleo, 'Gi1/0/10', 6, 'P1-CPD');

        return ['nucleo' => $nucleo, 'odf' => $odf, 'router' => $router];
    }

    private function plantaBaja(array $cpd): array
    {
        $cuarto = $this->ambiente(0, 'Cuarto de telecomunicaciones');
        $rack = $this->equipo('Rack 24U', $cuarto, ['x' => 22, 'y' => 70], ['capacidad_rack_u' => 24]);
        $odf = $this->montado('Furukawa ODF 12 LC', $rack, 24);
        $pp1 = $this->montado('Panduit Cat6 24 puertos', $rack, 22);
        $sw = $this->montado('Cisco Catalyst 2960X-48TS-L', $rack, 21);
        $pp2 = $this->montado('Panduit Cat6 24 puertos', $rack, 20);
        $this->estatica($sw, '172.16.0.3');
        $this->subida($cpd, 1, $odf, $sw, 18);

        $tomas = new Tomas([$pp1, $pp2], $sw, 'PB');

        // Laboratorios: PC del docente y 10 de estudiantes.
        foreach (['Laboratorio de Computación 1' => 12, 'Laboratorio de Computación 2' => 20] as $nombre => $metros) {
            $lab = $this->ambiente(0, $nombre);
            $this->puestos($lab, $tomas, array_fill(0, 11, ['HP ProDesk 400 G7', self::PC_LAB]), $metros);
        }
        $this->puestos($this->ambiente(0, 'Secretaría y Kardex'), $tomas, [
            ['HP ProDesk 400 G7', self::PC_OFICINA], ['HP ProDesk 400 G7', self::PC_OFICINA], ['HP LaserJet Pro M404dn', [], '172.16.0.21'],
        ], 26);

        $docentes = $this->ambiente(0, 'Sala de Docentes');
        $apDocentes = $this->puestos($docentes, $tomas, [
            ['Ubiquiti UniFi U6 Pro', [], '172.16.0.31'], ['HP ProDesk 400 G7', self::PC_OFICINA], ['HP ProDesk 400 G7', self::PC_OFICINA],
            ['HP ProDesk 400 G7', self::PC_OFICINA], ['HP LaserJet Pro M404dn', [], '172.16.0.22'],
            ['Lenovo ThinkPad E14', self::LAPTOP], ['Lenovo ThinkPad E14', self::LAPTOP],
        ], 30);
        $biblioteca = $this->ambiente(0, 'Biblioteca');
        $apBiblioteca = $this->puestos($biblioteca, $tomas, [
            ['Ubiquiti UniFi U6 Pro', [], '172.16.0.32'], ['HP ProDesk 400 G7', self::PC_LAB], ['HP ProDesk 400 G7', self::PC_LAB], ['HP ProDesk 400 G7', self::PC_OFICINA],
            ['Lenovo ThinkPad E14', self::LAPTOP], ['Lenovo ThinkPad E14', self::LAPTOP],
        ], 22);
        $apPasillo = $this->enPasillo(0, 'Ubiquiti UniFi U6 Pro', $tomas, 15, '172.16.0.33');

        return [
            'ap_docentes' => $apDocentes[0], 'ap_biblioteca' => $apBiblioteca[0], 'ap_pasillo' => $apPasillo,
            'laptops_docentes' => $this->laptops($apDocentes), 'laptops_biblioteca' => $this->laptops($apBiblioteca),
        ];
    }

    private function piso1(array $cpd): array
    {
        $cuarto = $this->ambiente(1, 'CuartoRedes');
        $rack = $this->equipo('Rack 24U', $cuarto, ['x' => 22, 'y' => 70], ['capacidad_rack_u' => 24]);
        $odf = $this->montado('Furukawa ODF 12 LC', $rack, 24);
        $pp1 = $this->montado('Panduit Cat6 24 puertos', $rack, 22);
        $sw = $this->montado('Cisco Catalyst 2960X-48TS-L', $rack, 21);
        $this->estatica($sw, '172.16.0.4');
        $this->subida($cpd, 2, $odf, $sw, 30);

        $tomas = new Tomas([$pp1], $sw, 'P1');
        $direccion = $this->puestos($this->ambiente(1, 'Direccion'), $tomas, [
            ['HP ProDesk 400 G7', self::PC_OFICINA], ['HP ProDesk 400 G7', self::PC_OFICINA], ['HP LaserJet Pro M404dn', [], '172.16.0.23'],
            ['Lenovo ThinkPad E14', self::LAPTOP],
        ], 40);
        $this->puestos($this->ambiente(1, 'Área Desarrollo de Software'), $tomas, array_fill(0, 8, ['HP ProDesk 400 G7', self::PC_DESARROLLO]), 32);
        $this->puestos($this->ambiente(1, 'Área Soporte y Mantenimiento'), $tomas, [
            ...array_fill(0, 4, ['HP ProDesk 400 G7', self::PC_OFICINA]), ['HP LaserJet Pro M404dn', [], '172.16.0.24'],
        ], 10);
        $this->puestos($this->ambiente(1, 'Área de Redes Wan-Lan'), $tomas, array_fill(0, 4, ['HP ProDesk 400 G7', self::PC_OFICINA]), 38);
        $apPasillo = $this->enPasillo(1, 'Ubiquiti UniFi U6 Pro', $tomas, 15, '172.16.0.34');

        return ['ap_pasillo' => $apPasillo, 'laptops_direccion' => $this->laptops($direccion)];
    }

    /** Tres redes por SSID y las laptops conectadas a la que les corresponde (mismo piso). */
    private function wifiDelEdificio(array $pb, array $p1): void
    {
        $redes = [
            'docentes' => $this->red($pb['ap_docentes'], 'UPEA-Docentes', 'wpa2', 'Docentes2026', '5', 36),
            'biblioteca' => $this->red($pb['ap_biblioteca'], 'UPEA-Biblioteca', 'wpa2', 'Biblioteca2026', '5', 44),
            'pasillo_pb' => $this->red($pb['ap_pasillo'], 'UPEA-Estudiantes', 'abierta', null, '2.4', 6),
            'admin' => $this->red($p1['ap_pasillo'], 'UTIC-Administrativo', 'wpa3', 'UticAdmin2026', '5', 149),
        ];
        $laptops = [
            [$pb['laptops_docentes'][0], 'docentes'], [$pb['laptops_docentes'][1], 'docentes'],
            [$pb['laptops_biblioteca'][0], 'biblioteca'], [$pb['laptops_biblioteca'][1], 'pasillo_pb'],
            [$p1['laptops_direccion'][0], 'admin'],
        ];
        foreach ($laptops as [$laptop, $red]) {
            [$red, $clave] = $redes[$red];
            $this->wifi->conectar($laptop, $red, $clave, $this->autor);
        }
    }

    /** @param  list<Dispositivo>  $equipos */
    private function laptops(array $equipos): array
    {
        return array_values(array_filter($equipos, fn (Dispositivo $d) => $d->modelo->tipo->icono === 'laptop'));
    }

    private function red(Dispositivo $ap, string $ssid, string $seguridad, ?string $clave, string $banda, int $canal): array
    {
        $red = $this->wifi->crearRed($ap, ['ssid' => $ssid, 'seguridad' => $seguridad, 'clave' => $clave, 'banda' => $banda, 'canal' => $canal]);

        return [$red, $clave];
    }

    /** Fibra multimodo del switch de acceso al núcleo: patch cord, troncal entre ODF y patch cord. */
    private function subida(array $cpd, int $hilo, Dispositivo $odf, Dispositivo $sw, float $metros): void
    {
        $this->cable($cpd['nucleo'], "Te1/1/{$hilo}", $cpd['odf'], "F{$hilo}", 'parcheo', 2, 'Fibra multimodo', 'OM3');
        $this->cable($cpd['odf'], "F{$hilo}", $odf, 'F1', 'troncal', $metros, 'Fibra multimodo', 'OM3', "TR-CPD-F{$hilo}");
        $this->cable($odf, 'F1', $sw, 'Gi1/0/49', 'parcheo', 2, 'Fibra multimodo', 'OM3');
    }

    /**
     * Equipos de un ambiente en grilla, cada uno cableado al rack del piso.
     *
     * @param  list<array{0: string, 1: array<string, mixed>, 2?: string}>  $equipos  [modelo, atributos, IP estática]; las laptops, sin cable
     * @return list<Dispositivo>
     */
    private function puestos(Ambiente $amb, Tomas $tomas, array $equipos, float $metros): array
    {
        $posiciones = $this->grilla($amb, count($equipos));

        return array_map(function (array $e, array $pos) use ($amb, $tomas, $metros) {
            $equipo = $this->equipo($e[0], $amb, $pos, $e[1]);
            if (isset($e[2])) {
                $this->estatica($equipo, $e[2]);
            }
            // Las laptops van por Wi-Fi: sin cable.
            if ($equipo->modelo->tipo->icono === 'laptop') {
                return $equipo;
            }
            [$pp, $n, $puertoSw] = $tomas->siguiente();
            $this->punto($equipo, 'eth0', $pp, $n, $tomas->switch, $puertoSw, $metros + $n % 4, $tomas->etiqueta($pp, $n));

            return $equipo;
        }, $equipos, $posiciones);
    }

    /** Equipo en el pasillo (área común): su posición es la del plano del piso. */
    private function enPasillo(int $nivel, string $modelo, Tomas $tomas, float $metros, string $ip): Dispositivo
    {
        $pasillo = $this->ambientes["{$nivel}:area_comun"];
        $ap = $this->equipo($modelo, $pasillo, ['x' => 420, 'y' => 250]);
        $this->estatica($ap, $ip);
        [$pp, $n, $puertoSw] = $tomas->siguiente();
        $this->punto($ap, 'eth0', $pp, $n, $tomas->switch, $puertoSw, $metros, $tomas->etiqueta($pp, $n));

        return $ap;
    }

    /** Cable horizontal del equipo al patch panel (cara posterior) y patch cord del panel al switch. */
    private function punto(Dispositivo $equipo, string $puerto, Dispositivo $pp, int $n, Dispositivo $sw, string $puertoSw, float $metros, string $etiqueta): void
    {
        $this->cable($equipo, $puerto, $pp, "P{$n}", 'horizontal', $metros, etiqueta: $etiqueta);
        $this->cable($pp, "P{$n}", $sw, $puertoSw, 'parcheo', 0.5);
    }

    /** Registra el equipo (queda por ubicar) y lo ubica como desde el diagramador: toma nombre y queda «En uso». */
    private function equipo(string $modelo, Ambiente $amb, ?array $pos, array $extra = [], ?Dispositivo $rack = null, ?int $u = null): Dispositivo
    {
        $modelo = $this->modelos[$modelo];
        $fabricante = $modelo->fabricante->nombre;
        [$serie, $oui] = self::FABRICANTES[$fabricante] ?? [null, null];
        $n = ++$this->correlativo;
        $activo = ! $modelo->tipo->es_pasivo && ! $modelo->tipo->es_rack;
        $capacidad = $extra['capacidad_rack_u'] ?? null;
        unset($extra['capacidad_rack_u']);

        $d = $this->dispositivos->registrar([
            'modelo_dispositivo_id' => $modelo->id,
            'codigo_patrimonial' => sprintf('UPEA-TA-%04d', $n),
            'numero_serie' => $serie ? sprintf('%sTA%06d', $serie, 410000 + $n) : null,
            'direccion_mac' => $oui && $activo ? sprintf('%s:A7:%02X:%02X', $oui, intdiv($n, 256), $n % 256) : null,
            'custodio_id' => $this->custodio($amb, $modelo),
            'capacidad_rack_u' => $capacidad,
            'atributos' => $extra,
            'fecha_adquisicion' => '2025-03-14',
            'proveedor' => 'Infotec S.R.L.',
            'garantia_hasta' => $activo ? '2028-03-14' : null,
        ], $this->autor);

        $ubicacion = ['ambiente_id' => $amb->id];
        if ($rack) {
            $ubicacion += ['rack_id' => $rack->id, 'posicion_rack_u' => $u];
        } elseif ($pos) {
            $ubicacion += ['plano_x' => $pos['x'], 'plano_y' => $pos['y']];
        }

        return $this->cicloVida->ubicar($d, $ubicacion, $this->autor);
    }

    private function montado(string $modelo, Dispositivo $rack, int $u, array $atributos = []): Dispositivo
    {
        return $this->equipo($modelo, $this->ambientes["id:{$rack->ambiente_id}"], null, $atributos, $rack, $u);
    }

    /**
     * @param  string  $tramo  horizontal | troncal | parcheo (la cara del patch panel se deduce del tramo)
     */
    private function cable(Dispositivo $a, string $pa, Dispositivo $b, string $pb, string $tramo, float $metros, string $tipo = 'UTP', string $categoria = 'Cat6', ?string $etiqueta = null): void
    {
        $cable = TipoCable::where('nombre', $tipo)->firstOrFail();
        $this->conexiones->conectar([
            'tipo_cable_id' => $cable->id,
            'categoria_cable_id' => CategoriaCable::where('tipo_cable_id', $cable->id)->where('nombre', $categoria)->value('id'),
            'tramo' => $tramo,
            'etiqueta' => $etiqueta,
            'longitud_m' => $metros,
            'a' => ['interfaz_id' => $this->puerto($a, $pa)],
            'b' => ['interfaz_id' => $this->puerto($b, $pb)],
        ], $this->autor);
    }

    private function puerto(Dispositivo $d, string $nombre): int
    {
        return $d->interfaces()->where('nombre', $nombre)->valueOrFail('id');
    }

    private function estatica(Dispositivo $d, string $ip): void
    {
        $d->forceFill([
            'modo_ip' => 'estatica', 'direccion_ip' => $ip, 'prefijo_ip' => self::RED['prefijo'],
            'puerta_enlace_ip' => self::RED['ip'], 'dns_ip' => self::RED['dns'],
            // Los switches administrables tienen IP de gestión; sin ella el sistema los toma como no administrables.
            'ip_fabrica' => $d->modelo->tipo->icono === 'switch' ? '192.168.1.254' : null,
        ])->save();
    }

    /** Posiciones dentro del ambiente, en filas y columnas que no se salen de su borde. */
    private function grilla(Ambiente $amb, int $n): array
    {
        $ancho = max((int) $amb->plano_ancho, 150);
        $alto = max((int) $amb->plano_alto, 150);
        $columnas = max(1, (int) ceil(sqrt($n * $ancho / $alto)));
        $filas = (int) ceil($n / $columnas);
        $x0 = 8;
        $y0 = 22;
        $pasoX = $columnas > 1 ? ($ancho - self::ICONO['ancho'] - 8 - $x0) / ($columnas - 1) : 0;
        $pasoY = $filas > 1 ? ($alto - self::ICONO['alto'] - 8 - $y0) / ($filas - 1) : 0;

        return array_map(fn (int $i) => [
            'x' => (int) round($x0 + ($i % $columnas) * $pasoX),
            'y' => (int) round($y0 + intdiv($i, $columnas) * $pasoY),
        ], range(0, $n - 1));
    }

    /** Responsable según el ambiente: el de servidores en el CPD, el de laboratorios en los laboratorios, etc. */
    private function custodio(Ambiente $amb, ModeloDispositivo $modelo): ?int
    {
        if ($modelo->tipo->es_pasivo || $amb->unidad_organizacional_id === null) {
            return null;
        }
        $cargo = match (true) {
            in_array($modelo->tipo->icono, ['servidor', 'nas'], true) => 'Administrador de sistemas',
            in_array($modelo->tipo->icono, ['router', 'switch', 'access_point', 'rack', 'odf', 'patch_panel'], true) => 'Técnico de redes',
            str_starts_with($amb->nombre, 'Laboratorio') => 'Encargado de laboratorio',
            default => null,
        };
        $custodios = Custodio::where('unidad_organizacional_id', $amb->unidad_organizacional_id)->where('activo', true)->orderBy('id');

        return ($cargo ? (clone $custodios)->where('cargo', $cargo)->value('id') : null) ?? $custodios->value('id');
    }

    private function ambiente(int $nivel, string $nombre): Ambiente
    {
        return $this->ambientes["{$nivel}:{$nombre}"]
            ?? throw new \RuntimeException("Falta el ambiente «{$nombre}» en el nivel {$nivel} de ".self::EDIFICIO.'.');
    }

    private function cargarAmbientes(Edificio $edificio): void
    {
        $edificio->pisos()->whereNull('dado_de_baja_en')->with(['ambientes' => fn ($q) => $q->whereNull('dado_de_baja_en')])->get()
            ->each(function ($piso) {
                foreach ($piso->ambientes as $a) {
                    $this->ambientes["{$piso->nivel}:".($a->es_area_comun ? 'area_comun' : $a->nombre)] = $a;
                    $this->ambientes["id:{$a->id}"] = $a;
                }
            });
    }

    /** Usa los modelos del catálogo si existen; si no, los crea con sus puertos. */
    private function cargarModelos(): void
    {
        $serie = fn (string $prefijo, int $desde, int $hasta, string $medio) => array_map(fn ($i) => ["{$prefijo}{$i}", $medio], range($desde, $hasta));
        $catalogo = [
            // nombre => [tipo, fabricante, U, puertos]
            'HP ProDesk 400 G7' => ['PC de escritorio', 'HP', null, [['eth0', 'cobre']]],
            'Lenovo ThinkPad E14' => ['Laptop', 'Lenovo', null, [['eth0', 'cobre'], ['wlan0', 'inalambrico']]],
            'HP LaserJet Pro M404dn' => ['Impresora', 'HP', null, [['eth0', 'cobre']]],
            'Cisco ISR 4331' => ['Router', 'Cisco', 1, $serie('Gi0/0/', 0, 2, 'cobre')],
            'Cisco Catalyst 9300-24T' => ['Switch', 'Cisco', 1, [...$serie('Gi1/0/', 1, 24, 'cobre'), ...$serie('Te1/1/', 1, 8, 'fibra')]],
            'Cisco Catalyst 2960X-48TS-L' => ['Switch', 'Cisco', 1, [...$serie('Gi1/0/', 1, 48, 'cobre'), ...$serie('Gi1/0/', 49, 52, 'fibra')]],
            'Ubiquiti UniFi U6 Pro' => ['Access point', 'Ubiquiti', null, [['eth0', 'cobre'], ['wlan0', 'inalambrico']]],
            'Dell PowerEdge R740' => ['Servidor', 'Dell', 2, [...$serie('eno', 1, 4, 'cobre'), ['idrac', 'cobre']]],
            'Synology RS1221+' => ['NAS', 'Synology', 2, $serie('eth', 1, 4, 'cobre')],
            'Rack 42U' => ['Rack', 'Genérico', null, []],
            'Rack 24U' => ['Rack', 'Genérico', null, []],
            'Panduit Cat6 24 puertos' => ['Patch panel', 'Panduit', 1, $serie('P', 1, 24, 'cobre')],
            'Furukawa ODF 12 LC' => ['Distribuidor de fibra (ODF)', 'Furukawa', 1, $serie('F', 1, 12, 'fibra')],
        ];
        foreach ($catalogo as $nombre => [$tipo, $marca, $u, $puertos]) {
            $this->modelos[$nombre] = ModeloDispositivo::with('tipo', 'fabricante')->where('nombre', $nombre)->first()
                ?? $this->crearModelo($this->tipo($tipo), $marca, $nombre, $u, $puertos);
        }
    }

    private function crearModelo(TipoDispositivo $tipo, string $marca, string $nombre, ?int $u, array $puertos): ModeloDispositivo
    {
        $modelo = ModeloDispositivo::create([
            'tipo_dispositivo_id' => $tipo->id, 'fabricante_id' => Fabricante::firstOrCreate(['nombre' => $marca])->id,
            'nombre' => $nombre, 'unidades_rack' => $u,
        ]);
        foreach ($puertos as $i => [$puerto, $medio]) {
            $modelo->puertos()->create(['nombre' => $puerto, 'posicion' => $i + 1, 'medio' => $medio, 'tiene_caras' => $tipo->es_pasivo]);
        }

        return $modelo->load('tipo', 'fabricante');
    }

    /** Las bases creadas antes no tienen la impresora en su catálogo: se agrega si falta. */
    private function tipo(string $nombre): TipoDispositivo
    {
        return TipoDispositivo::where('nombre', $nombre)->first() ?? TipoDispositivo::create([
            'categoria_dispositivo_id' => CategoriaDispositivo::where('nombre', 'Equipos informáticos')->value('id'),
            'nombre' => $nombre, 'icono' => 'impresora', 'es_pasivo' => false, 'es_rack' => false, 'prefijo_nombre' => 'IMP',
        ]);
    }
}

/** Puertos de patch panel libres del rack de un piso, en orden, con el puerto del switch que les corresponde. */
final class Tomas
{
    private int $usadas = 0;

    /** @param  list<Dispositivo>  $paneles */
    public function __construct(private array $paneles, public Dispositivo $switch, private string $piso) {}

    /** @return array{0: Dispositivo, 1: int, 2: string} panel, puerto del panel, puerto del switch */
    public function siguiente(): array
    {
        $i = $this->usadas++;
        $panel = $this->paneles[intdiv($i, 24)] ?? throw new \RuntimeException("No quedan puertos en los patch panels de {$this->piso}.");

        return [$panel, $i % 24 + 1, 'Gi1/0/'.($i + 1)];
    }

    /** Etiqueta del cable horizontal: piso, panel y puerto (PB-PP2-07). */
    public function etiqueta(Dispositivo $panel, int $n): string
    {
        return sprintf('%s-PP%d-%02d', $this->piso, array_search($panel, $this->paneles, true) + 1, $n);
    }
}
