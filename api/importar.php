<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

const TAMANO_MAXIMO_IMPORTACION = 5242880;
const FILAS_MAXIMAS_IMPORTACION = 500;
const VIGENCIA_LOTE_IMPORTACION = 1800;

function definiciones_columnas_importacion(): array
{
    return [
        'productos' => [
            'permitidas' => ['clave', 'descripcion', 'corte', 'medida', 'azucar', 'presentacion', 'unidad'],
            'requeridas' => ['clave', 'descripcion', 'presentacion', 'unidad'],
        ],
        'almacenes' => [
            'permitidas' => ['nombre', 'descripcion'],
            'requeridas' => ['nombre'],
        ],
        'ordenes_compra' => [
            'permitidas' => ['cliente', 'producto_clave', 'cantidad'],
            'requeridas' => ['cliente', 'producto_clave', 'cantidad'],
        ],
        'movimientos' => [
            'permitidas' => [
                'tipo_movimiento', 'tarima', 'producto_clave', 'cantidad', 'unidad',
                'almacen_origen', 'almacen_destino', 'referencia', 'po_folio', 'motivo',
                'proceso_produccion_id', 'produccion_con_diferencia',
            ],
            'requeridas' => ['tipo_movimiento', 'producto_clave', 'cantidad'],
        ],
    ];
}

function leer_xml_seguro(string $contenido): DOMDocument
{
    if (str_contains($contenido, '<!DOCTYPE')) {
        throw new InvalidArgumentException('El archivo contiene una declaración XML no permitida.');
    }
    $documento = new DOMDocument();
    $documento->resolveExternals = false;
    $documento->substituteEntities = false;
    if (!$documento->loadXML($contenido, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOCDATA)) {
        throw new InvalidArgumentException('El archivo Excel contiene una hoja XML no válida.');
    }
    return $documento;
}

function concatenar_textos_xml(DOMXPath $xpath, string $consulta, DOMNode $contexto): string
{
    $nodos = $xpath->query($consulta, $contexto);
    if ($nodos === false) {
        throw new InvalidArgumentException('El archivo Excel contiene texto con formato no válido.');
    }
    $texto = '';
    foreach ($nodos as $nodo) {
        $texto .= $nodo->textContent;
    }
    return $texto;
}

function leer_entrada_excel(ZipArchive $archivo, string $nombre, int $limite = TAMANO_MAXIMO_IMPORTACION): string
{
    $estadistica = $archivo->statName($nombre);
    if (!$estadistica || $estadistica['size'] > $limite) {
        throw new InvalidArgumentException('El archivo Excel contiene una hoja demasiado grande o incompleta.');
    }
    $contenido = $archivo->getFromName($nombre);
    if (!is_string($contenido)) {
        throw new InvalidArgumentException('No se pudo leer una hoja del archivo Excel.');
    }
    return $contenido;
}

function indice_columna_excel(string $referencia): int
{
    if (!preg_match('/^([A-Z]+)[0-9]+$/i', $referencia, $coincidencias)) {
        throw new InvalidArgumentException('El archivo Excel contiene una referencia de celda inválida.');
    }
    $indice = 0;
    foreach (str_split(strtoupper($coincidencias[1])) as $letra) {
        $indice = $indice * 26 + ord($letra) - 64;
    }
    if ($indice > 20) {
        throw new InvalidArgumentException('Las plantillas admiten hasta 20 columnas.');
    }
    return $indice - 1;
}

function parsear_excel(string $contenido): array
{
    $rutaTemporal = tempnam(sys_get_temp_dir(), 'gba-import-');
    if ($rutaTemporal === false) {
        throw new RuntimeException('No se pudo preparar el archivo Excel.');
    }
    try {
        if (file_put_contents($rutaTemporal, $contenido) === false) {
            throw new RuntimeException('No se pudo guardar temporalmente el archivo Excel.');
        }
        $archivo = new ZipArchive();
        if ($archivo->open($rutaTemporal) !== true) {
            throw new InvalidArgumentException('El archivo no es un libro Excel .xlsx válido.');
        }
        try {
            $documentoLibro = leer_xml_seguro(leer_entrada_excel($archivo, 'xl/workbook.xml'));
            $xpathLibro = new DOMXPath($documentoLibro);
            $xpathLibro->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $xpathLibro->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $hoja = $xpathLibro->query('/s:workbook/s:sheets/s:sheet')->item(0);
            if (!$hoja instanceof DOMElement) {
                throw new InvalidArgumentException('El libro Excel no tiene hojas para importar.');
            }
            $idRelacion = $hoja->getAttributeNS(
                'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                'id'
            );
            $documentoRelaciones = leer_xml_seguro(leer_entrada_excel(
                $archivo,
                'xl/_rels/workbook.xml.rels'
            ));
            $xpathRelaciones = new DOMXPath($documentoRelaciones);
            $xpathRelaciones->registerNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
            $destino = null;
            foreach ($xpathRelaciones->query('/p:Relationships/p:Relationship') as $relacion) {
                if (
                    $relacion instanceof DOMElement
                    && $relacion->getAttribute('Id') === $idRelacion
                    && $relacion->getAttribute('TargetMode') !== 'External'
                ) {
                    $destino = $relacion->getAttribute('Target');
                    break;
                }
            }
            if (!$destino) {
                throw new InvalidArgumentException('No se encontró la primera hoja del libro Excel.');
            }
            $partesRuta = [];
            foreach (explode('/', ltrim($destino, '/')) as $parte) {
                if ($parte === '' || $parte === '.') {
                    continue;
                }
                if ($parte === '..') {
                    array_pop($partesRuta);
                } else {
                    $partesRuta[] = $parte;
                }
            }
            $rutaHoja = $partesRuta[0] === 'xl'
                ? implode('/', $partesRuta)
                : 'xl/' . implode('/', $partesRuta);
            if (!str_starts_with($rutaHoja, 'xl/worksheets/')) {
                throw new InvalidArgumentException('La primera hoja del libro Excel no es válida.');
            }

            $cadenasCompartidas = [];
            if ($archivo->locateName('xl/sharedStrings.xml') !== false) {
                $documentoCadenas = leer_xml_seguro(leer_entrada_excel(
                    $archivo,
                    'xl/sharedStrings.xml',
                    TAMANO_MAXIMO_IMPORTACION
                ));
                $xpathCadenas = new DOMXPath($documentoCadenas);
                $xpathCadenas->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($xpathCadenas->query('/s:sst/s:si') as $item) {
                    $cadenasCompartidas[] = concatenar_textos_xml($xpathCadenas, './/s:t', $item);
                }
            }

            $documentoHoja = leer_xml_seguro(leer_entrada_excel($archivo, $rutaHoja));
            $xpathHoja = new DOMXPath($documentoHoja);
            $xpathHoja->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $filas = [];
            foreach ($xpathHoja->query('/s:worksheet/s:sheetData/s:row') as $filaXml) {
                if (!$filaXml instanceof DOMElement) {
                    continue;
                }
                $celdas = [];
                foreach ($xpathHoja->query('./s:c', $filaXml) as $celda) {
                    if (!$celda instanceof DOMElement) {
                        continue;
                    }
                    $indice = indice_columna_excel($celda->getAttribute('r'));
                    $tipoCelda = $celda->getAttribute('t');
                    if ($tipoCelda === 'inlineStr') {
                        $valor = concatenar_textos_xml($xpathHoja, './s:is//s:t', $celda);
                    } else {
                        $nodoValor = $xpathHoja->query('./s:v', $celda)->item(0);
                        $valor = $nodoValor?->textContent ?? '';
                        if ($tipoCelda === 's' && $valor !== '') {
                            $valor = $cadenasCompartidas[(int) $valor] ?? '';
                        }
                    }
                    $celdas[$indice] = trim((string) $valor);
                }
                if ($celdas) {
                    $ultimaColumna = max(array_keys($celdas));
                    $valoresFila = array_fill(0, $ultimaColumna + 1, '');
                    foreach ($celdas as $indice => $valor) {
                        $valoresFila[$indice] = $valor;
                    }
                    $filas[] = ['numero' => (int) $filaXml->getAttribute('r'), 'celdas' => $valoresFila];
                    if (count($filas) > FILAS_MAXIMAS_IMPORTACION + 1) {
                        throw new InvalidArgumentException('El lote excede el máximo de 500 filas.');
                    }
                }
            }
            return $filas;
        } finally {
            $archivo->close();
        }
    } finally {
        if (is_file($rutaTemporal)) {
            unlink($rutaTemporal);
        }
    }
}

function parsear_csv(string $contenido): array
{
    if (str_starts_with($contenido, "\xFF\xFE")) {
        $contenido = iconv('UTF-16LE', 'UTF-8//IGNORE', substr($contenido, 2)) ?: '';
    } elseif (str_starts_with($contenido, "\xFE\xFF")) {
        $contenido = iconv('UTF-16BE', 'UTF-8//IGNORE', substr($contenido, 2)) ?: '';
    }
    $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
    $primeraLinea = strtok($contenido, "\r\n") ?: '';
    $delimitador = ',';
    foreach ([',', ';', "\t"] as $posibleDelimitador) {
        if (count(str_getcsv($primeraLinea, $posibleDelimitador, '"', '')) > count(str_getcsv($primeraLinea, $delimitador, '"', ''))) {
            $delimitador = $posibleDelimitador;
        }
    }
    $flujo = fopen('php://temp', 'w+b');
    if ($flujo === false) {
        throw new RuntimeException('No se pudo procesar el archivo CSV.');
    }
    fwrite($flujo, $contenido);
    rewind($flujo);
    $filas = [];
    $numero = 0;
    while (($celdas = fgetcsv($flujo, null, $delimitador, '"', '')) !== false) {
        $numero++;
        if (count($filas) > FILAS_MAXIMAS_IMPORTACION + 1) {
            fclose($flujo);
            throw new InvalidArgumentException('El lote excede el máximo de 500 filas.');
        }
        $filas[] = ['numero' => $numero, 'celdas' => array_map(
            static fn ($celda): string => trim((string) ($celda ?? '')),
            $celdas
        )];
    }
    fclose($flujo);
    return $filas;
}

function url_exportacion_hoja(string $url): string
{
    if (strlen($url) > 2048) {
        throw new InvalidArgumentException('El enlace de Google Sheets es demasiado largo.');
    }
    $partes = parse_url($url);
    if (
        !is_array($partes)
        || strtolower($partes['scheme'] ?? '') !== 'https'
        || strtolower($partes['host'] ?? '') !== 'docs.google.com'
        || isset($partes['user'])
        || isset($partes['pass'])
        || (isset($partes['port']) && $partes['port'] !== 443)
    ) {
        throw new InvalidArgumentException('Usa un enlace HTTPS válido de una hoja de Google Sheets.');
    }
    $rutaPublicada = preg_match(
        '#^/spreadsheets/d/e/([A-Za-z0-9_-]{10,200})(?:/(?:pub|pubhtml))?/?$#',
        $partes['path'] ?? '',
        $coincidencias
    ) === 1;
    if (!$rutaPublicada && !preg_match('#^/spreadsheets/d/([A-Za-z0-9_-]{10,200})(?:/|$)#', $partes['path'] ?? '', $coincidencias)) {
        throw new InvalidArgumentException('Usa un enlace HTTPS válido de una hoja de Google Sheets.');
    }
    parse_str($partes['query'] ?? '', $parametros);
    $gid = (string) ($parametros['gid'] ?? '');
    if ($gid === '' && isset($partes['fragment']) && preg_match('/(?:^|&)gid=([0-9]+)/', $partes['fragment'], $coincidenciasGid)) {
        $gid = $coincidenciasGid[1];
    }
    if ($gid !== '' && !ctype_digit($gid)) {
        throw new InvalidArgumentException('La pestaña indicada en el enlace de Google Sheets no es válida.');
    }
    $ruta = $rutaPublicada
        ? '/spreadsheets/d/e/' . $coincidencias[1] . '/pub?output=csv'
        : '/spreadsheets/d/' . $coincidencias[1] . '/export?format=csv';
    return 'https://docs.google.com' . $ruta . ($gid !== '' ? '&gid=' . $gid : '');
}

function descargar_hoja_publica(string $url): string
{
    $actual = url_exportacion_hoja($url);
    for ($intento = 0; $intento < 4; $intento++) {
        $cuerpo = '';
        $cabeceras = [];
        $excedioLimite = false;
        $curl = curl_init($actual);
        if ($curl === false) {
            throw new RuntimeException('No se pudo iniciar la descarga de Google Sheets.');
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $linea) use (&$cabeceras): int {
                $separador = strpos($linea, ':');
                if ($separador !== false) {
                    $cabeceras[strtolower(trim(substr($linea, 0, $separador)))] = trim(substr($linea, $separador + 1));
                }
                return strlen($linea);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $fragmento) use (&$cuerpo, &$excedioLimite): int {
                if (strlen($cuerpo) + strlen($fragmento) > TAMANO_MAXIMO_IMPORTACION) {
                    $excedioLimite = true;
                    return 0;
                }
                $cuerpo .= $fragmento;
                return strlen($fragmento);
            },
        ]);
        $resultado = curl_exec($curl);
        $estado = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($excedioLimite) {
            throw new InvalidArgumentException('La hoja de cálculo excede el límite de 5 MB.');
        }
        if ($resultado === false && $estado === 0) {
            throw new InvalidArgumentException('No se pudo leer la hoja publicada. Verifica el enlace y su acceso público.');
        }
        if ($estado >= 300 && $estado < 400 && isset($cabeceras['location'])) {
            $siguiente = parse_url($cabeceras['location']);
            if (!is_array($siguiente)) {
                throw new InvalidArgumentException('Google Sheets devolvió una redirección no válida.');
            }
            $host = strtolower($siguiente['host'] ?? '');
            if ($host === 'accounts.google.com') {
                throw new InvalidArgumentException(
                    'Google pide iniciar sesión para abrir esta hoja. En Google Sheets, cambia el acceso general a "Cualquier persona con el enlace" como lector, o publícala en la web.'
                );
            }
            $hostPermitido = $host === 'docs.google.com'
                || preg_match('/^[a-z0-9.-]+\\.googleusercontent\\.com$/', $host);
            if (
                strtolower($siguiente['scheme'] ?? '') !== 'https'
                || !$hostPermitido
                || isset($siguiente['user'])
                || isset($siguiente['pass'])
                || (isset($siguiente['port']) && $siguiente['port'] !== 443)
            ) {
                throw new InvalidArgumentException('Google Sheets devolvió un destino de descarga no permitido.');
            }
            $actual = $cabeceras['location'];
            continue;
        }
        if ($estado !== 200 || str_contains(strtolower($cabeceras['content-type'] ?? ''), 'text/html')) {
            throw new InvalidArgumentException(
                'No se pudo leer la hoja. Configura "Cualquier persona con el enlace" como lector o publícala en la web.'
            );
        }
        return $cuerpo;
    }
    throw new InvalidArgumentException('Google Sheets excedió el número permitido de redirecciones.');
}

function cargar_filas_archivo(): array
{
    $fuente = texto_escalar($_POST, 'fuente');
    if ($fuente === 'google') {
        $contenido = descargar_hoja_publica(texto_escalar($_POST, 'hoja_url'));
        return ['nombre' => 'Google Sheets.csv', 'filas' => parsear_csv($contenido)];
    }
    if ($fuente !== 'archivo' || !isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
        throw new InvalidArgumentException('Selecciona un archivo o un enlace público de Google Sheets.');
    }
    $archivo = $_FILES['archivo'];
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'] ?? '')) {
        throw new InvalidArgumentException('No se pudo recibir el archivo. Vuelve a seleccionarlo.');
    }
    if (($archivo['size'] ?? 0) < 1 || $archivo['size'] > TAMANO_MAXIMO_IMPORTACION) {
        throw new InvalidArgumentException('El archivo debe tener un tamaño máximo de 5 MB.');
    }
    $extension = strtolower(pathinfo((string) ($archivo['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['csv', 'xlsx'], true)) {
        throw new InvalidArgumentException('El formato debe ser .xlsx o .csv. Los archivos .xls no son compatibles.');
    }
    $contenido = file_get_contents($archivo['tmp_name']);
    if (!is_string($contenido)) {
        throw new RuntimeException('No se pudo leer el archivo seleccionado.');
    }
    return [
        'nombre' => basename((string) $archivo['name']),
        'filas' => $extension === 'xlsx' ? parsear_excel($contenido) : parsear_csv($contenido),
    ];
}

function armar_registros_importacion(string $tipo, array $filasLeidas): array
{
    $definiciones = definiciones_columnas_importacion();
    if (!isset($definiciones[$tipo])) {
        throw new InvalidArgumentException('Selecciona un tipo de información válido.');
    }
    if (count($filasLeidas) < 2) {
        throw new InvalidArgumentException('El archivo debe incluir encabezados y al menos una fila con datos.');
    }
    $encabezados = array_map(static function ($valor): string {
        $encabezado = mb_strtolower(trim((string) $valor), 'UTF-8');
        $encabezado = preg_replace(
            '/\s+\(obligatorias?:\s*[^)]*\)\s*$/u',
            '',
            $encabezado
        ) ?? $encabezado;
        return trim($encabezado);
    }, $filasLeidas[0]['celdas']);
    if (isset($encabezados[0])) {
        $encabezados[0] = preg_replace('/^\xEF\xBB\xBF/', '', $encabezados[0]) ?? $encabezados[0];
    }
    if (count(array_unique($encabezados)) !== count($encabezados)) {
        throw new InvalidArgumentException('El archivo tiene encabezados repetidos.');
    }
    $permitidas = $definiciones[$tipo]['permitidas'];
    $desconocidas = array_values(array_diff(array_filter($encabezados), $permitidas));
    if ($desconocidas) {
        throw new InvalidArgumentException('Encabezado no reconocido: ' . implode(', ', $desconocidas) . '.');
    }
    $faltantes = array_values(array_diff($definiciones[$tipo]['requeridas'], $encabezados));
    if ($faltantes) {
        throw new InvalidArgumentException('Faltan columnas requeridas: ' . implode(', ', $faltantes) . '.');
    }
    $registros = [];
    foreach (array_slice($filasLeidas, 1) as $fila) {
        $valores = $fila['celdas'];
        if (!array_filter($valores, static fn ($valor): bool => trim((string) $valor) !== '')) {
            continue;
        }
        if (count($registros) >= FILAS_MAXIMAS_IMPORTACION) {
            throw new InvalidArgumentException('El lote excede el máximo de 500 filas.');
        }
        $registro = ['_fila' => (int) $fila['numero']];
        foreach ($encabezados as $indice => $encabezado) {
            if ($encabezado !== '') {
                $registro[$encabezado] = trim((string) ($valores[$indice] ?? ''));
            }
        }
        $registros[] = $registro;
    }
    if (!$registros) {
        throw new InvalidArgumentException('No se encontraron filas con datos para importar.');
    }
    return $registros;
}

function campo_importacion(array $fila, string $campo, int $numeroFila, bool $requerido = false, int $maximo = 220): string
{
    $valor = trim((string) ($fila[$campo] ?? ''));
    if ($requerido && $valor === '') {
        throw new InvalidArgumentException("Fila {$numeroFila}: falta el valor requerido '{$campo}'.");
    }
    if (mb_strlen($valor, 'UTF-8') > $maximo) {
        throw new InvalidArgumentException("Fila {$numeroFila}: '{$campo}' excede {$maximo} caracteres.");
    }
    return $valor;
}

function validar_registro_importacion(string $tipo, array $fila, PDO $conexion): array
{
    $numero = (int) $fila['_fila'];
    try {
        if ($tipo === 'productos') {
            $registro = [
                '_fila' => $numero,
                'clave' => strtoupper(campo_importacion($fila, 'clave', $numero, true, 32)),
                'descripcion' => campo_importacion($fila, 'descripcion', $numero, true, 180),
                'corte' => campo_importacion($fila, 'corte', $numero, false, 100),
                'medida' => campo_importacion($fila, 'medida', $numero, false, 100),
                'azucar' => campo_importacion($fila, 'azucar', $numero, false, 100),
                'presentacion' => campo_importacion($fila, 'presentacion', $numero, true, 120),
                'unidad' => campo_importacion($fila, 'unidad', $numero, true, 32),
            ];
            $consulta = $conexion->prepare('SELECT 1 FROM productos WHERE clave = ?');
            $consulta->execute([$registro['clave']]);
            if ($consulta->fetchColumn()) {
                throw new InvalidArgumentException("Fila {$numero}: la clave de producto '{$registro['clave']}' ya existe.");
            }
            return $registro;
        }
        if ($tipo === 'almacenes') {
            $registro = [
                '_fila' => $numero,
                'nombre' => campo_importacion($fila, 'nombre', $numero, true, 100),
                'descripcion' => campo_importacion($fila, 'descripcion', $numero, false, 220),
            ];
            $consulta = $conexion->prepare('SELECT 1 FROM almacenes WHERE nombre = ?');
            $consulta->execute([$registro['nombre']]);
            if ($consulta->fetchColumn()) {
                throw new InvalidArgumentException("Fila {$numero}: el almacén '{$registro['nombre']}' ya existe.");
            }
            return $registro;
        }
        if ($tipo === 'ordenes_compra') {
            $registro = [
                '_fila' => $numero,
                'cliente' => campo_importacion($fila, 'cliente', $numero, true, 160),
                'producto_clave' => strtoupper(campo_importacion($fila, 'producto_clave', $numero, true, 32)),
                'cantidad' => cantidad_positiva(campo_importacion($fila, 'cantidad', $numero, true, 40)),
            ];
            $consulta = $conexion->prepare('SELECT unidad FROM productos WHERE clave = ? AND activo = 1');
            $consulta->execute([$registro['producto_clave']]);
            if (!$consulta->fetchColumn()) {
                throw new InvalidArgumentException("Fila {$numero}: el producto '{$registro['producto_clave']}' no existe o está inactivo.");
            }
            return $registro;
        }

        $registro = [
            '_fila' => $numero,
            'tipo_movimiento' => campo_importacion($fila, 'tipo_movimiento', $numero, true, 32),
            'tarima' => strtoupper(campo_importacion($fila, 'tarima', $numero, false, 40)),
            'producto_clave' => strtoupper(campo_importacion($fila, 'producto_clave', $numero, true, 32)),
            'cantidad' => cantidad_positiva(campo_importacion($fila, 'cantidad', $numero, true, 40)),
            'unidad' => campo_importacion($fila, 'unidad', $numero, false, 32),
            'almacen_origen' => campo_importacion($fila, 'almacen_origen', $numero, false, 100),
            'almacen_destino' => campo_importacion($fila, 'almacen_destino', $numero, false, 100),
            'referencia' => campo_importacion($fila, 'referencia', $numero, false, 120),
            'po_folio' => strtoupper(campo_importacion($fila, 'po_folio', $numero, false, 40)),
            'motivo' => campo_importacion($fila, 'motivo', $numero, false, 500),
            'proceso_produccion_id' => campo_importacion($fila, 'proceso_produccion_id', $numero, false, 20),
            'produccion_con_diferencia' => strtolower(campo_importacion($fila, 'produccion_con_diferencia', $numero, false, 5)),
        ];
        $tiposMovimiento = [
            'recepcion', 'maquila_iqf', 'salida_produccion', 'entrada_produccion',
            'traspaso', 'embarque', 'detector_metales', 'ajuste_entrada', 'ajuste_salida',
        ];
        if (!in_array($registro['tipo_movimiento'], $tiposMovimiento, true)) {
            throw new InvalidArgumentException("Fila {$numero}: tipo_movimiento no válido.");
        }
        $consultaProducto = $conexion->prepare('SELECT unidad FROM productos WHERE clave = ? AND activo = 1');
        $consultaProducto->execute([$registro['producto_clave']]);
        $unidadProducto = $consultaProducto->fetchColumn();
        if ($unidadProducto === false) {
            throw new InvalidArgumentException("Fila {$numero}: el producto '{$registro['producto_clave']}' no existe o está inactivo.");
        }
        if ($registro['unidad'] !== '' && $registro['unidad'] !== $unidadProducto) {
            throw new InvalidArgumentException("Fila {$numero}: la unidad no coincide con el producto.");
        }
        $soloDestino = ['recepcion', 'maquila_iqf', 'entrada_produccion', 'ajuste_entrada'];
        $soloOrigen = ['salida_produccion', 'embarque', 'ajuste_salida'];
        if (in_array($registro['tipo_movimiento'], $soloDestino, true) && ($registro['almacen_origen'] !== '' || $registro['almacen_destino'] === '')) {
            throw new InvalidArgumentException("Fila {$numero}: indica solo el almacén destino.");
        }
        if (in_array($registro['tipo_movimiento'], $soloOrigen, true) && ($registro['almacen_origen'] === '' || $registro['almacen_destino'] !== '')) {
            throw new InvalidArgumentException("Fila {$numero}: indica solo el almacén origen.");
        }
        if ($registro['tipo_movimiento'] === 'traspaso' && (
            $registro['almacen_origen'] === ''
            || $registro['almacen_destino'] === ''
            || $registro['almacen_origen'] === $registro['almacen_destino']
        )) {
            throw new InvalidArgumentException("Fila {$numero}: el traspaso requiere almacenes distintos.");
        }
        if ($registro['tipo_movimiento'] === 'detector_metales') {
            if ($registro['almacen_origen'] === '' || ($registro['almacen_destino'] !== '' && $registro['almacen_origen'] !== $registro['almacen_destino'])) {
                throw new InvalidArgumentException("Fila {$numero}: el detector requiere el almacén de la tarima.");
            }
            $registro['almacen_destino'] = $registro['almacen_origen'];
        }
        if (in_array($registro['tipo_movimiento'], ['recepcion', 'maquila_iqf'], true) && $registro['referencia'] === '') {
            throw new InvalidArgumentException("Fila {$numero}: recepción y maquila requieren referencia.");
        }
        if (str_starts_with($registro['tipo_movimiento'], 'ajuste_') && $registro['motivo'] === '') {
            throw new InvalidArgumentException("Fila {$numero}: el ajuste requiere un motivo.");
        }
        if ($registro['tipo_movimiento'] === 'embarque' && $registro['po_folio'] === '') {
            throw new InvalidArgumentException("Fila {$numero}: el embarque requiere po_folio.");
        }
        if (!in_array($registro['produccion_con_diferencia'], ['', '0', '1', 'no', 'si', 'sí'], true)) {
            throw new InvalidArgumentException("Fila {$numero}: produccion_con_diferencia debe ser 0 o 1.");
        }
        $diferenciaProduccion = in_array($registro['produccion_con_diferencia'], ['1', 'si', 'sí'], true);
        $registro['produccion_con_diferencia'] = $diferenciaProduccion;
        if ($registro['tipo_movimiento'] === 'entrada_produccion') {
            $idProceso = filter_var($registro['proceso_produccion_id'], FILTER_VALIDATE_INT);
            if (!$idProceso || $idProceso < 1) {
                throw new InvalidArgumentException("Fila {$numero}: la entrada de producción requiere proceso_produccion_id.");
            }
            validar_proceso_produccion(
                $conexion,
                (int) $idProceso,
                (float) $registro['cantidad'],
                (string) $unidadProducto,
                $diferenciaProduccion,
                $registro['motivo']
            );
            $registro['proceso_produccion_id'] = (int) $idProceso;
        } elseif ($registro['proceso_produccion_id'] !== '' || $diferenciaProduccion) {
            throw new InvalidArgumentException("Fila {$numero}: el vínculo de producción solo aplica a entrada_produccion.");
        }
        $tiposConFolioAutomatico = ['recepcion', 'maquila_iqf', 'entrada_produccion'];
        if ($registro['tarima'] === '' && !in_array($registro['tipo_movimiento'], $tiposConFolioAutomatico, true)) {
            throw new InvalidArgumentException("Fila {$numero}: indica tarima para este movimiento.");
        }
        foreach (['almacen_origen', 'almacen_destino'] as $campo) {
            if ($registro[$campo] !== '') {
                buscar_almacen_id($registro[$campo]);
            }
        }
        validar_ruta_producto(
            $registro['tipo_movimiento'],
            $registro['producto_clave'],
            $registro['almacen_origen'],
            $registro['almacen_destino']
        );
        if ($registro['tipo_movimiento'] === 'embarque') {
            $consultaPO = $conexion->prepare('SELECT estado, producto_clave FROM ordenes_compra WHERE clave = ?');
            $consultaPO->execute([$registro['po_folio']]);
            $orden = $consultaPO->fetch();
            if (!$orden || $orden['estado'] !== 'Abierta' || $orden['producto_clave'] !== $registro['producto_clave']) {
                throw new InvalidArgumentException("Fila {$numero}: la PO no existe, no está abierta o corresponde a otro producto.");
            }
        }
        return $registro;
    } catch (DomainException | InvalidArgumentException $error) {
        if (str_starts_with($error->getMessage(), "Fila {$numero}:")) {
            throw $error;
        }
        throw new InvalidArgumentException("Fila {$numero}: " . $error->getMessage(), 0, $error);
    }
}

function validar_lote_importacion(string $tipo, array $filas, PDO $conexion): array
{
    $registros = [];
    $errores = [];
    $clavesEnArchivo = [];
    foreach ($filas as $fila) {
        try {
            $registro = validar_registro_importacion($tipo, $fila, $conexion);
            if (in_array($tipo, ['productos', 'almacenes'], true)) {
                $clave = mb_strtolower($registro[$tipo === 'productos' ? 'clave' : 'nombre'], 'UTF-8');
                if (isset($clavesEnArchivo[$clave])) {
                    throw new InvalidArgumentException("Fila {$registro['_fila']}: el identificador está repetido en este archivo.");
                }
                $clavesEnArchivo[$clave] = true;
            }
            $registros[] = $registro;
        } catch (DomainException | InvalidArgumentException $error) {
            $errores[] = ['fila' => (int) $fila['_fila'], 'mensaje' => $error->getMessage()];
        }
    }
    return ['registros' => $registros, 'errores' => $errores];
}

function importar_registros_estaticos(string $tipo, array $registros): array
{
    $conexion = conexion_bd();
    $conexion->beginTransaction();
    try {
        foreach ($registros as $registro) {
            if ($tipo === 'productos') {
                $conexion->prepare(
                    'INSERT INTO productos (clave, descripcion, corte, medida, azucar, presentacion, unidad)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $registro['clave'], $registro['descripcion'], $registro['corte'], $registro['medida'],
                    $registro['azucar'], $registro['presentacion'], $registro['unidad'],
                ]);
            } elseif ($tipo === 'almacenes') {
                $conexion->prepare('INSERT INTO almacenes (nombre, descripcion) VALUES (?, ?)')
                    ->execute([$registro['nombre'], $registro['descripcion']]);
            } else {
                $consultaUnidad = $conexion->prepare('SELECT unidad FROM productos WHERE clave = ? AND activo = 1');
                $consultaUnidad->execute([$registro['producto_clave']]);
                $unidad = $consultaUnidad->fetchColumn();
                if ($unidad === false) {
                    throw new DomainException("Fila {$registro['_fila']}: el producto ya no está disponible.");
                }
                $folio = siguiente_folio($conexion, 'orden_compra');
                $conexion->prepare(
                    'INSERT INTO ordenes_compra (clave, cliente, producto_clave, cantidad, unidad)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$folio, $registro['cliente'], $registro['producto_clave'], $registro['cantidad'], $unidad]);
            }
        }
        $conexion->commit();
    } catch (PDOException $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        if ($error->getCode() === '23000') {
            throw new DomainException('No se importó el lote porque un registro ya existe o dejó de ser válido.', 0, $error);
        }
        throw $error;
    } catch (Throwable $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        throw $error;
    }
    return ['completado' => true, 'importados' => count($registros), 'duplicados' => 0];
}

function importar_movimientos(array $usuario, array $registros): array
{
    $ocurrencias = [];
    $importados = 0;
    $duplicados = 0;
    foreach ($registros as $registro) {
        $fila = (int) $registro['_fila'];
        unset($registro['_fila']);
        $contenidoCanonico = json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($contenidoCanonico)) {
            throw new RuntimeException('No se pudo preparar la llave de idempotencia del movimiento.');
        }
        $ocurrencias[$contenidoCanonico] = ($ocurrencias[$contenidoCanonico] ?? 0) + 1;
        $registro['clave_idempotencia'] = 'import-' . hash(
            'sha256',
            $usuario['id'] . ':' . $contenidoCanonico . ':' . $ocurrencias[$contenidoCanonico]
        );
        try {
            $resultado = crear_movimiento($usuario, $registro);
            if ($resultado['duplicado']) {
                $duplicados++;
            } else {
                $importados++;
            }
        } catch (DomainException | InvalidArgumentException $error) {
            return [
                'completado' => false,
                'importados' => $importados,
                'duplicados' => $duplicados,
                'fila_error' => $fila,
                'error' => $error->getMessage(),
            ];
        }
    }
    return ['completado' => true, 'importados' => $importados, 'duplicados' => $duplicados];
}

try {
    exigir_metodo('POST');
    $usuario = exigir_rol(['supervisor']);
    $esJson = str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
    $datosJson = $esJson ? datos_solicitud() : [];
    $accion = $esJson ? texto_escalar($datosJson, 'accion') : texto_escalar($_POST, 'accion');

    if ($accion === 'previsualizar') {
        $tipo = texto_escalar($_POST, 'tipo');
        $origen = cargar_filas_archivo();
        $filas = armar_registros_importacion($tipo, $origen['filas']);
        $validacion = validar_lote_importacion($tipo, $filas, conexion_bd());
        $_SESSION['lotes_importacion'] ??= [];
        foreach ($_SESSION['lotes_importacion'] as $id => $lote) {
            if (($lote['vence'] ?? 0) < time()) {
                unset($_SESSION['lotes_importacion'][$id]);
            }
        }
        $loteId = bin2hex(random_bytes(16));
        $_SESSION['lotes_importacion'][$loteId] = [
            'usuario_id' => (int) $usuario['id'],
            'tipo' => $tipo,
            'registros' => $validacion['registros'],
            'errores' => $validacion['errores'],
            'vence' => time() + VIGENCIA_LOTE_IMPORTACION,
        ];
        $muestra = array_slice($filas, 0, 10);
        responder_json([
            'lote_id' => $loteId,
            'tipo' => $tipo,
            'nombre_archivo' => $origen['nombre'],
            'total_filas' => count($filas),
            'filas_validas' => count($validacion['registros']),
            'errores' => $validacion['errores'],
            'muestra' => $muestra,
        ]);
    }

    if ($accion === 'importar') {
        $loteId = texto_escalar($datosJson, 'lote_id');
        $lote = $_SESSION['lotes_importacion'][$loteId] ?? null;
        if (
            !is_array($lote)
            || ($lote['usuario_id'] ?? null) !== (int) $usuario['id']
            || ($lote['vence'] ?? 0) < time()
        ) {
            unset($_SESSION['lotes_importacion'][$loteId]);
            throw new DomainException('La vista previa venció o pertenece a otra sesión. Vuelve a validar el archivo.');
        }
        if ($lote['errores']) {
            throw new DomainException('Corrige los errores de formato antes de importar el lote.');
        }
        $resultado = $lote['tipo'] === 'movimientos'
            ? importar_movimientos($usuario, $lote['registros'])
            : importar_registros_estaticos($lote['tipo'], $lote['registros']);
        if ($resultado['completado']) {
            unset($_SESSION['lotes_importacion'][$loteId]);
        }
        responder_json($resultado);
    }

    if ($accion === 'descartar') {
        $loteId = texto_escalar($datosJson, 'lote_id');
        $lote = $_SESSION['lotes_importacion'][$loteId] ?? null;
        if (!is_array($lote) || ($lote['usuario_id'] ?? null) !== (int) $usuario['id']) {
            throw new DomainException('La vista previa ya venció o no pertenece a esta sesión.');
        }
        unset($_SESSION['lotes_importacion'][$loteId]);
        responder_json(['descartado' => true]);
    }

    throw new InvalidArgumentException('Acción de importación no válida.');
} catch (Throwable $error) {
    error_api($error);
}
