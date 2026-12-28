<?php

namespace App\Services\ProxyDetection\Detectors;

use App\Services\ProxyDetection\ProxyDetectorInterface;
use App\Support\OutsideLookups;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class BaseProxyDetector implements ProxyDetectorInterface
{
    protected int $timeout = 5;

    protected function makeRequest(string $url, array $params = []): ?array
    {
        try {
            $response = Http::timeout($this->timeout)->get($url, $params);
            if ($response->successful()) {
                return $response->json();
            }
            Log::debug("{$this->getName()} request failed", [
                'host' => parse_url($url, PHP_URL_HOST), // the rest of the address holds the visitor's IP and the key
                'status' => $response->status(),
            ]);

            return null;
        } catch (\Throwable $e) {
            Log::debug("{$this->getName()} request error", [
                'host' => parse_url($url, PHP_URL_HOST),
                'error' => $e::class,
            ]);

            return null;
        }
    }

    /** Every detector but IspPatternDetector is given the visitor's address: off until the operator allows it. */
    public function isAvailable(): bool
    {
        return OutsideLookups::allowed(strtolower($this->getName()));
    }
}
