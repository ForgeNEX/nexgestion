<?php
/**
 * Generador de códigos QR sin dependencias (etiqueta del vehículo, 1.8.0).
 *
 * Modo byte, corrección de errores M (15 %), versiones 1-10 (hasta 213 bytes:
 * de sobra para el enlace de la app móvil). Devuelve la matriz de módulos o un
 * SVG listo para incrustar en la etiqueta. Sigue la norma ISO/IEC 18004:
 * patrones, Reed-Solomon GF(256), entrelazado por bloques y la máscara con
 * menor penalización.
 */

if (!function_exists('gtqr_matriz')) {
    /** @return list<list<bool>> Filas de módulos (true = negro). */
    function gtqr_matriz(string $texto): array
    {
        // [total de codewords, codewords de corrección M, bloques M] por versión.
        $tabla = [1 => [26, 10, 1], [44, 16, 1], [70, 26, 1], [100, 36, 2], [134, 48, 2], [172, 64, 4], [196, 72, 4], [242, 88, 4], [292, 110, 5], [346, 130, 5]];
        $bytes = array_values(unpack('C*', $texto) ?: []);
        $version = 0;
        foreach ($tabla as $v => [$total, $ec]) {
            $bitsCuenta = $v < 10 ? 8 : 16;
            if (4 + $bitsCuenta + 8 * count($bytes) <= ($total - $ec) * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new InvalidArgumentException('Texto demasiado largo para el QR de la etiqueta.');
        }
        [$total, $ecTotal, $bloques] = $tabla[$version];
        $capacidad = ($total - $ecTotal) * 8;

        // Flujo de bits: modo byte, longitud, datos, terminador y relleno.
        $bits = [];
        $poner = static function (int $valor, int $n) use (&$bits): void {
            for ($i = $n - 1; $i >= 0; $i--) {
                $bits[] = ($valor >> $i) & 1;
            }
        };
        $poner(0b0100, 4);
        $poner(count($bytes), $version < 10 ? 8 : 16);
        foreach ($bytes as $b) {
            $poner($b, 8);
        }
        $poner(0, min(4, $capacidad - count($bits)));
        $poner(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacidad; $pad ^= 0xEC ^ 0x11) {
            $poner($pad, 8);
        }
        $datos = [];
        foreach (array_chunk($bits, 8) as $octeto) {
            $datos[] = (int) bindec(implode('', $octeto));
        }

        // Reed-Solomon por bloque y entrelazado.
        $mul = static function (int $x, int $y): int {
            $z = 0;
            for ($i = 7; $i >= 0; $i--) {
                $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
                $z ^= (($y >> $i) & 1) * $x;
            }
            return $z;
        };
        $ecBloque = intdiv($ecTotal, $bloques);
        $divisor = array_fill(0, $ecBloque, 0);
        $divisor[$ecBloque - 1] = 1;
        $raiz = 1;
        for ($i = 0; $i < $ecBloque; $i++) {
            for ($j = 0; $j < $ecBloque; $j++) {
                $divisor[$j] = $mul($divisor[$j], $raiz);
                if ($j + 1 < $ecBloque) {
                    $divisor[$j] ^= $divisor[$j + 1];
                }
            }
            $raiz = $mul($raiz, 0x02);
        }
        $dataTotal = $total - $ecTotal;
        $cortos = $bloques - $dataTotal % $bloques;
        $lenCorto = intdiv($dataTotal, $bloques);
        $partes = [];
        $k = 0;
        for ($i = 0; $i < $bloques; $i++) {
            $len = $lenCorto + ($i < $cortos ? 0 : 1);
            $dat = array_slice($datos, $k, $len);
            $k += $len;
            $resto = array_fill(0, $ecBloque, 0);
            foreach ($dat as $b) {
                $factor = $b ^ array_shift($resto);
                $resto[] = 0;
                for ($j = 0; $j < $ecBloque; $j++) {
                    $resto[$j] ^= $mul($divisor[$j], $factor);
                }
            }
            $partes[] = [$dat, $resto];
        }
        $final = [];
        for ($i = 0; $i <= $lenCorto; $i++) {
            foreach ($partes as [$dat]) {
                if (isset($dat[$i])) {
                    $final[] = $dat[$i];
                }
            }
        }
        for ($i = 0; $i < $ecBloque; $i++) {
            foreach ($partes as [, $ec]) {
                $final[] = $ec[$i];
            }
        }

        // Matriz: patrones de función.
        $n = $version * 4 + 17;
        $m = array_fill(0, $n, array_fill(0, $n, false));
        $fn = array_fill(0, $n, array_fill(0, $n, false));
        $set = static function (int $x, int $y, bool $negro) use (&$m, &$fn): void {
            $m[$y][$x] = $negro;
            $fn[$y][$x] = true;
        };
        for ($i = 0; $i < $n; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                        $d = max(abs($dx), abs($dy));
                        $set($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        if ($version > 1) {
            $pos = $version < 7 ? [6, $n - 7] : [6, intdiv(6 + $n - 7, 2), $n - 7];
            $ult = count($pos) - 1;
            foreach ($pos as $i => $ax) {
                foreach ($pos as $j => $ay) {
                    if (($i === 0 && $j === 0) || ($i === 0 && $j === $ult) || ($i === $ult && $j === 0)) {
                        continue;
                    }
                    for ($dy = -2; $dy <= 2; $dy++) {
                        for ($dx = -2; $dx <= 2; $dx++) {
                            $set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                        }
                    }
                }
            }
        }
        $formato = static function (int $mascara) use ($set, $n): void {
            $dato = (0 << 3) | $mascara; // nivel M = 00
            $r = $dato;
            for ($i = 0; $i < 10; $i++) {
                $r = ($r << 1) ^ (($r >> 9) * 0x537);
            }
            $b = (($dato << 10) | $r) ^ 0x5412;
            $bit = static fn (int $i): bool => (($b >> $i) & 1) === 1;
            for ($i = 0; $i <= 5; $i++) {
                $set(8, $i, $bit($i));
            }
            $set(8, 7, $bit(6));
            $set(8, 8, $bit(7));
            $set(7, 8, $bit(8));
            for ($i = 9; $i < 15; $i++) {
                $set(14 - $i, 8, $bit($i));
            }
            for ($i = 0; $i < 8; $i++) {
                $set($n - 1 - $i, 8, $bit($i));
            }
            for ($i = 8; $i < 15; $i++) {
                $set(8, $n - 15 + $i, $bit($i));
            }
            $set(8, $n - 8, true);
        };
        $formato(0);
        if ($version >= 7) {
            $r = $version;
            for ($i = 0; $i < 12; $i++) {
                $r = ($r << 1) ^ (($r >> 11) * 0x1F25);
            }
            $b = ($version << 12) | $r;
            for ($i = 0; $i < 18; $i++) {
                $negro = (($b >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $c = intdiv($i, 3);
                $set($a, $c, $negro);
                $set($c, $a, $negro);
            }
        }

        // Codewords en zigzag.
        $i = 0;
        $totalBits = count($final) * 8;
        for ($der = $n - 1; $der >= 1; $der -= 2) {
            if ($der === 6) {
                $der = 5;
            }
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $der - $j;
                    $y = (($der + 1) & 2) === 0 ? $n - 1 - $vert : $vert;
                    if (!$fn[$y][$x] && $i < $totalBits) {
                        $m[$y][$x] = (($final[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }

        // Máscara con menor penalización.
        $condiciones = [
            static fn ($x, $y) => ($x + $y) % 2 === 0,
            static fn ($x, $y) => $y % 2 === 0,
            static fn ($x, $y) => $x % 3 === 0,
            static fn ($x, $y) => ($x + $y) % 3 === 0,
            static fn ($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
            static fn ($x, $y) => ($x * $y) % 2 + ($x * $y) % 3 === 0,
            static fn ($x, $y) => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
            static fn ($x, $y) => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
        ];
        $mejor = null;
        $mejorPen = PHP_INT_MAX;
        $base = $m;
        foreach ($condiciones as $mascara => $cond) {
            $m = $base;
            for ($y = 0; $y < $n; $y++) {
                for ($x = 0; $x < $n; $x++) {
                    if (!$fn[$y][$x] && $cond($x, $y)) {
                        $m[$y][$x] = !$m[$y][$x];
                    }
                }
            }
            $formato($mascara);
            $pen = gtqr_penalizacion($m);
            if ($pen < $mejorPen) {
                $mejorPen = $pen;
                $mejor = $m;
            }
        }
        return $mejor;
    }
}

if (!function_exists('gtqr_penalizacion')) {
    /** Penalización de la norma (rachas, bloques 2×2, falsos buscadores y equilibrio). */
    function gtqr_penalizacion(array $m): int
    {
        $n = count($m);
        $pen = 0;
        $negros = 0;
        $patron = static function (array $linea) use ($n): int {
            $p = 0;
            $racha = 1;
            for ($i = 1; $i <= $n; $i++) {
                if ($i < $n && $linea[$i] === $linea[$i - 1]) {
                    $racha++;
                    continue;
                }
                if ($racha >= 5) {
                    $p += 3 + $racha - 5;
                }
                $racha = 1;
            }
            $s = implode('', array_map(static fn ($v) => $v ? '1' : '0', $linea));
            $p += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
            return $p;
        };
        for ($y = 0; $y < $n; $y++) {
            $pen += $patron($m[$y]);
            $pen += $patron(array_column($m, $y));
            for ($x = 0; $x < $n; $x++) {
                $negros += $m[$y][$x] ? 1 : 0;
                if ($x < $n - 1 && $y < $n - 1 && $m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                    $pen += 3;
                }
            }
        }
        $pen += 10 * intdiv(abs($negros * 20 - $n * $n * 10), $n * $n);
        return $pen;
    }
}

if (!function_exists('gtqr_svg')) {
    /** SVG escalable (viewBox en módulos, con margen de 4) para imprimir nítido a cualquier tamaño. */
    function gtqr_svg(string $texto, string $clase = ''): string
    {
        $m = gtqr_matriz($texto);
        $n = count($m);
        $t = $n + 8;
        $d = '';
        foreach ($m as $y => $fila) {
            foreach ($fila as $x => $negro) {
                if ($negro) {
                    $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $t . ' ' . $t . '" shape-rendering="crispEdges"'
            . ($clase !== '' ? ' class="' . htmlspecialchars($clase, ENT_QUOTES) . '"' : '') . ' role="img" aria-label="Código QR">'
            . '<rect width="' . $t . '" height="' . $t . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
    }
}
