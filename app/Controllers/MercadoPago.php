<?php

namespace App\Controllers;

use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use Config\MercadoPago as MercadoPagoConfig;

class MercadoPago extends BaseController
{
    protected MercadoPagoConfig $mpConfig;
    protected OrderModel $orderModel;
    protected OrderItemModel $orderItemModel;
    protected ProductModel $productModel;

    public function __construct()
    {
        $this->mpConfig       = config(MercadoPagoConfig::class);
        $this->orderModel     = new OrderModel();
        $this->orderItemModel = new OrderItemModel();
        $this->productModel   = new ProductModel();
    }

    /**
     * Crea el pedido en la BD y genera una preferencia de Checkout Pro en Mercado Pago.
     * Ruta: POST /mercadopago/crear-preferencia
     */
    public function createPreference()
    {
        if (!$this->mpConfig->isConfigured()) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Mercado Pago no está configurado en el servidor.'
            ])->setStatusCode(500);
        }

        $customerName    = trim((string) $this->request->getPost('customer_name'));
        $customerPhone   = trim((string) $this->request->getPost('customer_phone'));
        $customerAddress = trim((string) $this->request->getPost('customer_address'));
        $notes           = trim((string) $this->request->getPost('notes'));
        $itemsRaw        = $this->request->getPost('items');

        if ($customerName === '' || $customerPhone === '' || empty($itemsRaw)) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Completá tu nombre, teléfono y agregá al menos un producto al pedido.'
            ])->setStatusCode(400);
        }

        $cartItems = is_string($itemsRaw) ? json_decode($itemsRaw, true) : $itemsRaw;
        if (!is_array($cartItems) || empty($cartItems)) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'El carrito no contiene productos válidos.'
            ])->setStatusCode(400);
        }

        // Validar precios reales contra la base de datos para evitar manipulación desde el navegador
        $validatedItems = [];
        $mpItems        = [];
        $summaryLines   = [];
        $total          = 0.0;

        foreach ($cartItems as $rawItem) {
            $productId = isset($rawItem['id']) ? (int) $rawItem['id'] : 0;
            $qty       = isset($rawItem['qty']) ? max(1, (int) $rawItem['qty']) : 1;

            $product = $productId > 0 ? $this->productModel->find($productId) : null;
            if (!$product || (float) $product['price'] <= 0) {
                continue;
            }

            $unitPrice = round((float) $product['price'], 2);
            $subtotal  = round($unitPrice * $qty, 2);
            $total    += $subtotal;

            $validatedItems[] = [
                'product_id' => (int) $product['id'],
                'name'       => (string) $product['name'],
                'quantity'   => $qty,
                'unit_price' => $unitPrice,
                'subtotal'   => $subtotal,
            ];

            $mpItems[] = [
                'id'          => (string) $product['id'],
                'title'       => mb_substr((string) $product['name'], 0, 250, 'UTF-8'),
                'description' => mb_substr((string) ($product['tag'] ?? 'La Boutique del Cerdo'), 0, 250, 'UTF-8'),
                'quantity'    => $qty,
                'currency_id' => $this->mpConfig->currency,
                'unit_price'  => $unitPrice,
            ];

            $summaryLines[] = '• ' . $qty . 'x ' . $product['name'] . ' ($ ' . number_format($subtotal, 0, ',', '.') . ')';
        }

        if (empty($validatedItems) || $total <= 0) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'No se encontraron productos válidos con precio para cobrar online.'
            ])->setStatusCode(400);
        }

        $userId = session()->get('isLoggedIn') ? (int) session()->get('id') : null;

        // 1. Registrar el pedido en la BD en estado pendiente de pago
        $orderId = (int) $this->orderModel->insert([
            'user_id'          => $userId,
            'customer_name'    => $customerName,
            'customer_phone'   => $customerPhone,
            'customer_address' => $customerAddress,
            'total'            => round($total, 2),
            'status'           => 'pending',
            'payment_method'   => 'mercadopago',
            'payment_status'   => 'pending',
            'notes'            => $notes,
            'items_summary'    => implode("\n", $summaryLines),
        ], true);

        if ($orderId <= 0) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'No se pudo registrar el pedido en la base de datos.'
            ])->setStatusCode(500);
        }

        foreach ($validatedItems as $item) {
            $this->orderItemModel->insert([
                'order_id'   => $orderId,
                'product_id' => $item['product_id'],
                'quantity'   => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'subtotal'   => $item['subtotal'],
            ]);
        }

        session()->set('last_mp_order_id', $orderId);

        // 2. Crear la preferencia en Mercado Pago
        $payer = [
            'name'  => $customerName,
            'phone' => [
                'number' => preg_replace('/\D/', '', $customerPhone),
            ],
        ];
        if (session()->get('isLoggedIn') && session()->get('email')) {
            $payer['email'] = (string) session()->get('email');
        }

        $prefResult = $this->requestMercadoPagoPreference($orderId, $mpItems, $payer);

        if (!$prefResult['ok']) {
            log_message('error', 'MercadoPago preference error for order #' . $orderId . ': ' . json_encode($prefResult));
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'No pudimos conectar con Mercado Pago: ' . ($prefResult['message'] ?? 'Error inesperado'),
            ])->setStatusCode(502);
        }

        $preference = $prefResult['data'];
        $initPoint  = $this->mpConfig->isSandbox()
            ? ($preference['sandbox_init_point'] ?? $preference['init_point'] ?? '')
            : ($preference['init_point'] ?? '');

        if ($initPoint === '') {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Mercado Pago no devolvió una URL de pago válida.'
            ])->setStatusCode(502);
        }

        // Guardar preference_id en el pedido
        $this->orderModel->update($orderId, [
            'mp_preference_id' => $preference['id'] ?? null,
        ]);

        return $this->response->setJSON([
            'status'        => 'success',
            'order_id'      => $orderId,
            'preference_id' => $preference['id'] ?? null,
            'init_point'    => $initPoint,
            'public_key'    => $this->mpConfig->publicKey,
        ]);
    }

    /**
     * Genera (o regenera) un link de pago de Mercado Pago para un pedido existente pendiente.
     * Ruta: GET /mercadopago/pagar/(:num)
     */
    public function payOrder(int $orderId)
    {
        if (!$this->mpConfig->isConfigured()) {
            return redirect()->to(base_url('/'))->with('error', 'Mercado Pago no está configurado.');
        }

        $order = $this->orderModel->find($orderId);
        if (!$order) {
            return redirect()->to(base_url('/'))->with('error', 'El pedido solicitado no existe.');
        }

        // Control básico de autorización
        $sessionUserId   = session()->get('isLoggedIn') ? (int) session()->get('id') : null;
        $sessionRole     = (string) (session()->get('role') ?? '');
        $lastSessionId   = (int) (session()->get('last_mp_order_id') ?? 0);

        $isOwner = ($sessionUserId !== null && (int) $order['user_id'] === $sessionUserId)
            || ($sessionRole === 'admin')
            || ($lastSessionId === $orderId);

        if (!$isOwner) {
            return redirect()->to(base_url('login'))->with('error', 'Iniciá sesión para abonar tu pedido.');
        }

        if (($order['payment_status'] ?? '') === 'approved') {
            return redirect()->to(base_url('mis-pedidos'))->with('info', 'El pedido #' . $orderId . ' ya se encuentra pagado.');
        }

        $orderItems = $this->orderItemModel->getItemsByOrder($orderId);
        $mpItems    = [];

        foreach ($orderItems as $item) {
            $unitPrice = round((float) $item['unit_price'], 2);
            if ($unitPrice <= 0) {
                continue;
            }
            $mpItems[] = [
                'id'          => (string) ($item['product_id'] ?? $item['id']),
                'title'       => mb_substr((string) ($item['product_name'] ?? 'Producto #' . $item['product_id']), 0, 250, 'UTF-8'),
                'quantity'    => max(1, (int) $item['quantity']),
                'currency_id' => $this->mpConfig->currency,
                'unit_price'  => $unitPrice,
            ];
        }

        if (empty($mpItems)) {
            $mpItems[] = [
                'id'          => 'order-' . $orderId,
                'title'       => 'Pedido #' . $orderId . ' - La Boutique del Cerdo',
                'quantity'    => 1,
                'currency_id' => $this->mpConfig->currency,
                'unit_price'  => round((float) $order['total'], 2),
            ];
        }

        $payer = [
            'name' => (string) $order['customer_name'],
        ];
        if (!empty($order['customer_phone'])) {
            $payer['phone'] = ['number' => preg_replace('/\D/', '', (string) $order['customer_phone'])];
        }
        if (session()->get('isLoggedIn') && session()->get('email')) {
            $payer['email'] = (string) session()->get('email');
        }

        $prefResult = $this->requestMercadoPagoPreference($orderId, $mpItems, $payer);
        if (!$prefResult['ok']) {
            return redirect()->back()->with('error', 'No pudimos iniciar el pago con Mercado Pago: ' . ($prefResult['message'] ?? 'Error'));
        }

        $preference = $prefResult['data'];
        $initPoint  = $this->mpConfig->isSandbox()
            ? ($preference['sandbox_init_point'] ?? $preference['init_point'] ?? '')
            : ($preference['init_point'] ?? '');

        if ($initPoint === '') {
            return redirect()->back()->with('error', 'Mercado Pago no devolvió una URL de pago válida.');
        }

        $this->orderModel->update($orderId, [
            'payment_method'   => 'mercadopago',
            'mp_preference_id' => $preference['id'] ?? null,
        ]);

        return redirect()->to($initPoint);
    }

    /**
     * Retorno de pago aprobado desde Mercado Pago.
     * Ruta: GET /mercadopago/exito
     */
    public function success()
    {
        return $this->handleReturn('approved');
    }

    /**
     * Retorno de pago pendiente/en proceso desde Mercado Pago.
     * Ruta: GET /mercadopago/pendiente
     */
    public function pending()
    {
        return $this->handleReturn('in_process');
    }

    /**
     * Retorno de pago rechazado o cancelado desde Mercado Pago.
     * Ruta: GET /mercadopago/error
     */
    public function failure()
    {
        return $this->handleReturn('rejected');
    }

    /**
     * Webhook de notificaciones instantáneas de Mercado Pago (server-to-server).
     * Ruta: POST /mercadopago/webhook (también responde GET para verificación)
     */
    public function webhook()
    {
        if (strtolower($this->request->getMethod()) === 'get') {
            return $this->response->setJSON(['status' => 'ok', 'service' => 'mercadopago-webhook']);
        }

        $rawBody = (string) $this->request->getBody();
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $type = (string) ($payload['type'] ?? $payload['topic'] ?? $this->request->getGet('type') ?? $this->request->getGet('topic') ?? '');
        $resourceId = (string) (
            $payload['data']['id']
            ?? $this->request->getGet('data.id')
            ?? $this->request->getGet('data_id')
            ?? $this->request->getGet('id')
            ?? ''
        );

        log_message('info', 'MercadoPago Webhook recibido: type=' . $type . ' id=' . $resourceId);

        if ($type === 'payment' && $resourceId !== '') {
            $paymentResult = $this->fetchMercadoPagoPayment($resourceId);
            if ($paymentResult['ok'] && !empty($paymentResult['data'])) {
                $payment         = $paymentResult['data'];
                $externalRef     = (int) ($payment['external_reference'] ?? 0);
                $mpStatus        = (string) ($payment['status'] ?? 'pending');
                $merchantOrderId = isset($payment['order']['id']) ? (string) $payment['order']['id'] : null;

                if ($externalRef > 0) {
                    $this->orderModel->syncMercadoPagoStatus(
                        $externalRef,
                        $mpStatus,
                        (string) ($payment['id'] ?? $resourceId),
                        $merchantOrderId
                    );
                }
            }
        } elseif ($type === 'merchant_order' && $resourceId !== '') {
            $moResult = $this->mpApiRequest('GET', '/merchant_orders/' . rawurlencode($resourceId));
            if ($moResult['ok'] && !empty($moResult['data'])) {
                $mo          = $moResult['data'];
                $externalRef = (int) ($mo['external_reference'] ?? 0);
                $payments    = $mo['payments'] ?? [];

                if ($externalRef > 0 && is_array($payments) && !empty($payments)) {
                    $latestPayment = end($payments);
                    $this->orderModel->syncMercadoPagoStatus(
                        $externalRef,
                        (string) ($latestPayment['status'] ?? 'pending'),
                        isset($latestPayment['id']) ? (string) $latestPayment['id'] : null,
                        (string) ($mo['id'] ?? $resourceId)
                    );
                }
            }
        }

        return $this->response->setStatusCode(200)->setJSON(['received' => true]);
    }

    /**
     * Procesa la redirección de retorno desde Checkout Pro verificando el pago real con la API de MP.
     */
    private function handleReturn(string $fallbackOutcome)
    {
        $paymentId       = (string) ($this->request->getGet('payment_id') ?? $this->request->getGet('collection_id') ?? '');
        $queryStatus     = (string) ($this->request->getGet('status') ?? $this->request->getGet('collection_status') ?? '');
        $externalRef     = (int) ($this->request->getGet('external_reference') ?? session()->get('last_mp_order_id') ?? 0);
        $merchantOrderId = (string) ($this->request->getGet('merchant_order_id') ?? '');

        if ($paymentId === 'null') {
            $paymentId = '';
        }
        if ($merchantOrderId === 'null') {
            $merchantOrderId = '';
        }

        $verifiedStatus = $queryStatus !== '' && $queryStatus !== 'null' ? $queryStatus : $fallbackOutcome;
        $paymentDetail  = null;

        // Verificar siempre contra la API oficial de Mercado Pago cuando llega un payment_id
        if ($paymentId !== '' && $this->mpConfig->isConfigured()) {
            $apiRes = $this->fetchMercadoPagoPayment($paymentId);
            if ($apiRes['ok'] && !empty($apiRes['data'])) {
                $paymentDetail  = $apiRes['data'];
                $verifiedStatus = (string) ($paymentDetail['status'] ?? $verifiedStatus);
                if (!empty($paymentDetail['external_reference'])) {
                    $externalRef = (int) $paymentDetail['external_reference'];
                }
                if ($merchantOrderId === '' && !empty($paymentDetail['order']['id'])) {
                    $merchantOrderId = (string) $paymentDetail['order']['id'];
                }
            }
        }

        $order = null;
        if ($externalRef > 0) {
            $this->orderModel->syncMercadoPagoStatus(
                $externalRef,
                $verifiedStatus,
                $paymentId !== '' ? $paymentId : null,
                $merchantOrderId !== '' ? $merchantOrderId : null
            );

            $order = $this->orderModel->find($externalRef);
            if ($order) {
                $order['items'] = $this->orderItemModel->getItemsByOrder($externalRef);
                session()->set('last_mp_order_id', $externalRef);
            }
        }

        $outcome = match ($verifiedStatus) {
            'approved'                                            => 'approved',
            'pending', 'in_process', 'authorized', 'in_mediation' => 'pending',
            default                                               => 'rejected',
        };

        return view('payment/result', [
            'outcome'         => $outcome,
            'verifiedStatus'  => $verifiedStatus,
            'order'           => $order,
            'paymentId'       => $paymentId,
            'merchantOrderId' => $merchantOrderId,
            'paymentDetail'   => $paymentDetail,
        ]);
    }

    /**
     * Crea una preferencia de Checkout Pro en la API REST de Mercado Pago.
     */
    private function requestMercadoPagoPreference(int $orderId, array $items, array $payer): array
    {
        $successUrl = base_url('mercadopago/exito');
        $failureUrl = base_url('mercadopago/error');
        $pendingUrl = base_url('mercadopago/pendiente');
        $webhookUrl = base_url('mercadopago/webhook');

        $payload = [
            'items'                => $items,
            'payer'                => $payer,
            'external_reference'   => (string) $orderId,
            'statement_descriptor' => 'LA BOUTIQUE CERDO',
            'back_urls'            => [
                'success' => $successUrl,
                'failure' => $failureUrl,
                'pending' => $pendingUrl,
            ],
        ];

        $isPublicHttps = str_starts_with($successUrl, 'https://')
            && !str_contains($successUrl, 'localhost')
            && !str_contains($successUrl, '127.0.0.1');

        if ($isPublicHttps) {
            $payload['auto_return']      = 'approved';
            $payload['notification_url'] = $webhookUrl;
        }

        return $this->mpApiRequest('POST', '/checkout/preferences', $payload);
    }

    /**
     * Consulta los datos verificados de un pago en la API REST de Mercado Pago.
     */
    private function fetchMercadoPagoPayment(string $paymentId): array
    {
        return $this->mpApiRequest('GET', '/v1/payments/' . rawurlencode($paymentId));
    }

    /**
     * Cliente HTTP cURL liviano para consumir la API oficial de Mercado Pago (compatible con XAMPP y Vercel).
     */
    private function mpApiRequest(string $method, string $endpoint, ?array $body = null): array
    {
        $url = rtrim($this->mpConfig->apiBaseUrl, '/') . $endpoint;
        $ch  = curl_init($url);

        $headers = [
            'Authorization: Bearer ' . $this->mpConfig->accessToken,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        }

        curl_setopt_array($ch, $options);

        $responseBody = curl_exec($ch);
        $curlError    = curl_error($ch);
        $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlError !== '') {
            return [
                'ok'        => false,
                'http_code' => $httpCode,
                'message'   => 'Error de conexión cURL: ' . $curlError,
                'data'      => null,
            ];
        }

        $decoded = json_decode($responseBody, true);
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'ok'        => true,
                'http_code' => $httpCode,
                'message'   => 'OK',
                'data'      => is_array($decoded) ? $decoded : [],
            ];
        }

        $errMsg = is_array($decoded)
            ? ($decoded['message'] ?? $decoded['error'] ?? ('HTTP ' . $httpCode))
            : ('HTTP ' . $httpCode);

        return [
            'ok'        => false,
            'http_code' => $httpCode,
            'message'   => (string) $errMsg,
            'data'      => $decoded,
        ];
    }
}
