<?php

namespace App\Services\Vinvoice;

use App\Models\NotificationSetting;

class VinvoiceClient
{
    public const CONFIG_KEY = 'vinvoice_config';

    private string $authBaseUrl;
    private string $apiBaseUrl;
    private string $authMode;
    private string $supplierTaxCode;
    private string $username;
    private string $password;
    private string $accessToken;
    private bool $verifySsl;
    private int $timeoutSeconds;

    public function __construct(?array $config = null)
    {
        $cfg = $config ?? self::loadConfig();
        $this->authBaseUrl = rtrim((string) ($cfg['auth_base_url'] ?? 'https://api-vinvoice.viettel.vn'), '/');
        $this->apiBaseUrl = rtrim((string) ($cfg['api_base_url'] ?? 'https://api-vinvoice.viettel.vn/services/einvoiceapplication/api'), '/');
        $this->authMode = (string) ($cfg['auth_mode'] ?? 'token');
        $this->supplierTaxCode = trim((string) ($cfg['supplier_tax_code'] ?? ''));
        $this->username = trim((string) ($cfg['username'] ?? ''));
        $this->password = (string) ($cfg['password'] ?? '');
        $this->accessToken = (string) ($cfg['access_token'] ?? '');
        $this->verifySsl = (bool) ($cfg['verify_ssl'] ?? true);
        $this->timeoutSeconds = max(10, (int) ($cfg['timeout'] ?? 90));
    }

    public static function defaultConfig(): array
    {
        return [
            'auth_base_url'      => (string) env('VINVOICE_AUTH_URL', 'https://api-vinvoice.viettel.vn'),
            'api_base_url'       => (string) env('VINVOICE_API_URL', 'https://api-vinvoice.viettel.vn/services/einvoiceapplication/api'),
            'auth_mode'          => (string) env('VINVOICE_AUTH_MODE', 'token'),
            'verify_ssl'         => filter_var(env('VINVOICE_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
            'supplier_tax_code'  => (string) env('VINVOICE_SUPPLIER_TAX_CODE', '2901946276'),
            'username'           => (string) env('VINVOICE_USERNAME', '2901946276'),
            'password'           => (string) env('VINVOICE_PASSWORD', '123456aB@'),
            'access_token'       => '',
            'token_saved_at'     => null,
            'tpt_invoice_type'   => (string) env('VINVOICE_TPT_TYPE', '1'),
            'tpt_template_code'  => (string) env('VINVOICE_TPT_TEMPLATE', '1/001'),
            'tpt_invoice_series' => (string) env('VINVOICE_TPT_SERIES', 'C22TGV'),
            'mpt_invoice_type'   => (string) env('VINVOICE_MPT_TYPE', '1'),
            'mpt_template_code'  => (string) env('VINVOICE_MPT_TEMPLATE', '1/002'),
            'mpt_invoice_series' => (string) env('VINVOICE_MPT_SERIES', 'C25MTT'),
            'cached_templates'   => [],
            'default_mode'       => 'tpt',
            'default_vat_percent'=> 10,
        ];
    }

    public static function loadConfig(): array
    {
        $saved = NotificationSetting::get(self::CONFIG_KEY, []);
        if (!is_array($saved)) {
            $saved = [];
        }
        return array_merge(self::defaultConfig(), $saved);
    }

    public static function saveConfig(array $config): array
    {
        $merged = array_merge(self::loadConfig(), $config);
        NotificationSetting::set(self::CONFIG_KEY, $merged);
        return $merged;
    }

    public function getSupplierTaxCode(): string
    {
        return $this->supplierTaxCode;
    }

    public function login(): array
    {
        $url = $this->authBaseUrl . '/auth/login';
        $res = $this->request('POST', $url, [
            'username' => $this->username,
            'password' => $this->password,
        ], 'json', false);

        if (!empty($res['json']['access_token'])) {
            $this->accessToken = (string) $res['json']['access_token'];
            self::saveConfig([
                'access_token'   => $this->accessToken,
                'token_saved_at' => now()->format('Y-m-d H:i:s'),
            ]);
        }

        return $res;
    }

    public function ensureAuthenticated(): ?array
    {
        if ($this->authMode === 'token' && $this->accessToken === '') {
            $loginRes = $this->login();
            if (empty($loginRes['json']['access_token'])) {
                return $loginRes;
            }
        }
        return null;
    }

    /**
     * Execute an authenticated V-Invoice call and refresh token once on 401/500.
     */
    public function executeWithRetry(callable $callback): array
    {
        $loginErr = $this->ensureAuthenticated();
        if ($loginErr !== null) {
            return $loginErr;
        }

        $res = $callback($this);
        if (!$res['ok'] && $this->authMode === 'token' && in_array((int) ($res['http_code'] ?? 0), [401, 500], true)) {
            $loginRes = $this->login();
            if (!empty($loginRes['json']['access_token'])) {
                $res = $callback($this);
            }
        }

        return $res;
    }

    public function getAllInvoiceTemplates(?string $taxCode = null, string $invoiceType = 'all'): array
    {
        $tax = trim((string) ($taxCode ?: $this->supplierTaxCode));
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceUtilsWS/getAllInvoiceTemplates');
        return $this->request('POST', $url, [
            'taxCode'     => $tax,
            'invoiceType' => $invoiceType,
        ], 'json', true);
    }

    public function previewInvoiceDraft(string $supplierTaxCode, array $payload): array
    {
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceUtilsWS/createInvoiceDraftPreview/' . rawurlencode($supplierTaxCode));
        return $this->request('POST', $url, $payload, 'json', true);
    }

    public function createOrUpdateInvoiceDraft(string $supplierTaxCode, array $payload): array
    {
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceWS/createOrUpdateInvoiceDraft/' . rawurlencode($supplierTaxCode));
        return $this->request('POST', $url, $payload, 'json', true);
    }

    public function createInvoice(string $supplierTaxCode, array $payload): array
    {
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceWS/createInvoice/' . rawurlencode($supplierTaxCode));
        return $this->request('POST', $url, $payload, 'json', true);
    }

    public function cancelTransactionInvoiceDraft(string $supplierTaxCode, string $transactionUuid): array
    {
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceWS/cancelTransactionInvoiceDraft');
        return $this->request('POST', $url, [
            'supplierTaxCode' => $supplierTaxCode,
            'transactionUuid' => $transactionUuid,
        ], 'form', true);
    }

    public function searchInvoiceByTransactionUuid(string $supplierTaxCode, string $transactionUuid, bool $withItemNames = true): array
    {
        $path = $withItemNames
            ? 'InvoiceAPI/InvoiceWS/searchInvoiceByTransactionUuidWithItemNames'
            : 'InvoiceAPI/InvoiceWS/searchInvoiceByTransactionUuid';
        $url = $this->apiEndpoint($path);

        return $this->request('POST', $url, [
            'supplierTaxCode' => $supplierTaxCode,
            'transactionUuid' => $transactionUuid,
        ], 'form', true);
    }

    public function getInvoiceRepresentationFile(array $params): array
    {
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceUtilsWS/getInvoiceRepresentationFile');
        return $this->request('POST', $url, $params, 'json', true);
    }

    public function createExchangeInvoiceFile(string $supplierTaxCode, string $invoiceNo, int $strIssueDateMs, string $exchangeUser): array
    {
        $url = $this->apiEndpoint('InvoiceAPI/InvoiceWS/createExchangeInvoiceFile');
        return $this->request('POST', $url, [
            'supplierTaxCode' => $supplierTaxCode,
            'invoiceNo'       => $invoiceNo,
            'strIssueDate'    => (string) $strIssueDateMs,
            'exchangeUser'    => $exchangeUser,
        ], 'form', true);
    }

    public function apiEndpoint(string $relativePath): string
    {
        return $this->apiBaseUrl . '/' . ltrim($relativePath, '/');
    }

    public function request(string $method, string $url, array $data, string $bodyType = 'json', bool $withAuth = true): array
    {
        $headers = [
            'Accept: application/json',
        ];

        if ($withAuth) {
            if ($this->authMode === 'basic') {
                $headers[] = 'Authorization: Basic ' . base64_encode($this->username . ':' . $this->password);
            } elseif ($this->accessToken !== '') {
                $headers[] = 'Cookie: access_token=' . $this->accessToken;
            }
        }

        if ($bodyType === 'form') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $rawBody = http_build_query($data);
        } else {
            $headers[] = 'Content-Type: application/json';
            $rawBody = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        }

        $ch = curl_init($url);
        $curlOpts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
        ];

        if ($this->verifySsl && defined('CURLSSLOPT_NATIVE_CA')) {
            $curlOpts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }

        if ($method !== 'GET') {
            $curlOpts[CURLOPT_POSTFIELDS] = $rawBody;
        }

        curl_setopt_array($ch, $curlOpts);

        $startedAt = microtime(true);
        $responseBody = curl_exec($ch);
        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = null;
        if (is_string($responseBody) && $responseBody !== '') {
            $tmp = json_decode($responseBody, true);
            if (is_array($tmp)) {
                $decoded = $tmp;
            }
        }

        $ok = ($curlError === '' && $httpCode >= 200 && $httpCode < 300);
        if ($ok && is_array($decoded) && !empty($decoded['errorCode'])) {
            $ok = false;
        }

        return [
            'ok'           => $ok,
            'http_code'    => $httpCode,
            'elapsed_ms'   => $elapsedMs,
            'curl_error'   => $curlError !== '' ? $curlError : null,
            'json'         => $decoded,
            'raw_response' => is_string($responseBody) ? $responseBody : '',
        ];
    }
}
