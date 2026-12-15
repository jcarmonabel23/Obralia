<?php

namespace App\Support\Export;

use App\Exceptions\ApiException;
use App\Models\Company;
use App\Models\Signature;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lo que identifica a la empresa en los reportes: su logo (si decide mostrarlo) y las firmas. */
final class Branding
{
    public const ROLES = [1 => 'Elaborado por', 2 => 'Revisado por', 3 => 'Aprobado por'];

    public const MAX_BYTES = 1024 * 1024;

    private const MAX_W = 600;

    private const MAX_H = 240;

    /** Logo como data URI para dompdf, o null si la empresa no lo usa en los reportes. */
    public static function logo(?Company $company): ?string
    {
        if (! $company?->show_logo) {
            return null;
        }
        $data = DB::table('company_logos')->where('company_id', $company->id)->value('data');

        return $data ? 'data:image/png;base64,'.$data : null;
    }

    /** Firmas activas en orden: elaborado, revisado y aprobado por. */
    public static function signatures(): Collection
    {
        return Signature::where('is_active', true)->orderBy('position')->get();
    }

    /**
     * Re-codifica la imagen subida como PNG (descarta metadatos y cualquier contenido extra del archivo) y la reduce
     * hasta 600 × 240 px. @return string PNG en base64
     */
    public static function normalize(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] < 16 || $info[1] < 16 || $info[0] * $info[1] > 25_000_000) {
            throw ApiException::unprocessable('LOGO_INVALID', 'El logo debe ser una imagen PNG o JPG válida.', ['logo' => ['El logo debe ser una imagen PNG o JPG válida.']]);
        }
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            throw ApiException::unprocessable('LOGO_INVALID', 'No se pudo leer la imagen.', ['logo' => ['No se pudo leer la imagen.']]);
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, self::MAX_W / $w, self::MAX_H / $h);
        [$nw, $nh] = [max(1, (int) round($w * $k)), max(1, (int) round($h * $k))];
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($dst, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return base64_encode($png);
    }
}
