<?php

namespace App\Services;

use App\Models\Link;
use App\Models\RetiredSlug;
use App\Support\QrPng;
use App\Support\ReservedSlugs;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class LinkService
{
    /** One key however the name was typed: /l/ABC and /l/abc open the same link, and both have to go when it changes. */
    public function cacheKey(string $slug): string
    {
        return 'slug:'.mb_strtolower($slug);
    }

    public function forgetCache(Link $link): void
    {
        Cache::forget($this->cacheKey($link->slug));
    }

    public function forgetCacheBySlug(string $slug): void
    {
        Cache::forget($this->cacheKey($slug));
    }

    public function generateQr(Link $link): void
    {
        $path = "qrcodes/{$link->slug}.png";
        Storage::disk('public')->makeDirectory('qrcodes');
        $fgColor = $this->hexToRgb($link->qr_fg_color ?? '#000000');
        $bgColor = $this->hexToRgb($link->qr_bg_color ?? '#ffffff');
        $qr = QrPng::render($link->qr_url, 512, array_values($fgColor), array_values($bgColor), 2);
        if (filled($link->qr_logo_url)) {
            $qr = $this->overlayLogo($qr, $link->qr_logo_url);
        }
        Storage::disk('public')->put($path, $qr);
        // The link has a new name: the picture under the old one is nobody's now, unless another link took that name.
        $old = $link->qr_code_path;
        if ($old && $old !== $path && ! Link::where('qr_code_path', $old)->whereKeyNot($link->id)->exists()) {
            Storage::disk('public')->delete($old);
        }
        $link->forceFill(['qr_code_path' => $path])->saveQuietly();
    }

    public function overlayLogo(string $qrImageData, string $logoUrl): string
    {
        try {
            $qrImage = imagecreatefromstring($qrImageData);
            if (! $qrImage) {
                return $qrImageData; // Return original if failed
            }
            // Checked and pinned in one step: the fetch goes to the addresses that passed UrlGuard, with no redirects.
            // No 'stream' option: Guzzle would then use PHP's stream handler, which ignores the curl options and so the pin.
            // The size limit is enforced by curl instead: the transfer is aborted once more than the limit has arrived.
            $logo = Http::timeout(5)->connectTimeout(3)
                ->withOptions(['allow_redirects' => false, 'curl' => PinnedFetch::curl($logoUrl) + [
                    CURLOPT_NOPROGRESS => false,
                    CURLOPT_PROGRESSFUNCTION => fn ($ch, $total, $received) => $received > QrPng::MAX_LOGO_BYTES ? 1 : 0,
                ]])
                ->get($logoUrl);
            if (! $logo->successful()) {
                return $qrImageData; // Return original if logo fetch failed
            }
            $logoData = $logo->body();
            $info = $logoData === '' || strlen($logoData) > QrPng::MAX_LOGO_BYTES ? false : @getimagesizefromstring($logoData);
            if (! $info || $info[0] > QrPng::MAX_LOGO_SIDE || $info[1] > QrPng::MAX_LOGO_SIDE) {
                return $qrImageData; // Too large, empty or not an image
            }
            $logoImage = @imagecreatefromstring($logoData);
            if (! $logoImage) {
                return $qrImageData; // Return original if logo invalid
            }
            $qrWidth = imagesx($qrImage);
            $qrHeight = imagesy($qrImage);
            $logoWidth = imagesx($logoImage);
            $logoHeight = imagesy($logoImage);
            $logoQrWidth = $qrWidth * 0.35;
            $logoQrHeight = $logoQrWidth; // Keep square
            $fromWidth = ($qrWidth - $logoQrWidth) / 2;
            $fromHeight = ($qrHeight - $logoQrHeight) / 2;
            $white = imagecolorallocate($qrImage, 255, 255, 255);
            imagefilledrectangle(
                $qrImage,
                (int) $fromWidth - 10,
                (int) $fromHeight - 10,
                (int) ($fromWidth + $logoQrWidth) + 10,
                (int) ($fromHeight + $logoQrHeight) + 10,
                $white
            );
            imagecopyresampled(
                $qrImage,
                $logoImage,
                (int) $fromWidth,
                (int) $fromHeight,
                0,
                0,
                (int) $logoQrWidth,
                (int) $logoQrHeight,
                $logoWidth,
                $logoHeight
            );
            ob_start();
            imagepng($qrImage);
            $result = ob_get_clean();
            imagedestroy($qrImage);
            imagedestroy($logoImage);

            return $result ?: $qrImageData;
        } catch (\Exception $e) {
            return $qrImageData;
        }
    }

    /**
     * Create a shortlink for the given user
     */
    public function createShortlink($user, string $url, string $title = 'Bio Link', bool $isPublic = false): Link
    {
        // Generate a unique slug
        $slug = $this->generateUniqueSlug();
        // Create the link using correct field names
        $link = Link::create([
            'user_id' => $user->id,
            'target_url' => $url,
            'slug' => $slug,
            'status' => 'active',
            'custom_title' => $title,
        ]);

        return $link;
    }

    /**
     * Generate a unique slug for the shortlink
     */
    protected function generateUniqueSlug(int $length = 6): string
    {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $slug = '';
        do {
            $slug = '';
            for ($i = 0; $i < $length; $i++) {
                $slug .= $characters[random_int(0, strlen($characters) - 1)];
            }
        } while (ReservedSlugs::isReserved($slug) || Link::where('slug', $slug)->exists() || RetiredSlug::isBlocked($slug));

        return $slug;
    }

    protected function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            'r' => hexdec(substr($hex, 0, 2)),
            'g' => hexdec(substr($hex, 2, 2)),
            'b' => hexdec(substr($hex, 4, 2)),
        ];
    }
}
