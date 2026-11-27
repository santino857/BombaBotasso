<?php

namespace App\Models;

use CodeIgniter\Model;

class OrderModel extends Model
{
    protected $table         = 'orders';
    protected $primaryKey    = 'id';
    protected $allowedFields = [
        'user_id',
        'customer_name',
        'customer_phone',
        'customer_address',
        'total',
        'status',
        'payment_method',
        'payment_status',
        'mp_preference_id',
        'mp_payment_id',
        'mp_merchant_order_id',
        'paid_at',
        'notes',
        'items_summary'
    ];
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Obtiene todos los pedidos de un usuario específico ordenados por fecha descendente
     */
    public function getOrdersByUser(int $userId): array
    {
        return $this->where('user_id', $userId)
                    ->orderBy('created_at', 'DESC')
                    ->findAll();
    }

    /**
     * Busca un pedido por su ID de pago de Mercado Pago
     */
    public function findByMpPaymentId(string $paymentId): ?array
    {
        $row = $this->where('mp_payment_id', $paymentId)->first();
        return $row ?: null;
    }

    /**
     * Actualiza el estado de pago de un pedido a partir de la respuesta de Mercado Pago
     */
    public function syncMercadoPagoStatus(
        int $orderId,
        string $mpStatus,
        ?string $paymentId = null,
        ?string $merchantOrderId = null
    ): bool {
        $order = $this->find($orderId);
        if (!$order) {
            return false;
        }

        $normalizedPaymentStatus = match ($mpStatus) {
            'approved'                      => 'approved',
            'pending', 'in_process', 'authorized', 'in_mediation' => 'in_process',
            'rejected'                      => 'rejected',
            'cancelled'                     => 'cancelled',
            'refunded', 'charged_back'      => 'refunded',
            default                         => 'pending',
        };

        $updateData = [
            'payment_method' => 'mercadopago',
            'payment_status' => $normalizedPaymentStatus,
        ];

        if (!empty($paymentId)) {
            $updateData['mp_payment_id'] = $paymentId;
        }

        if (!empty($merchantOrderId)) {
            $updateData['mp_merchant_order_id'] = $merchantOrderId;
        }

        if ($normalizedPaymentStatus === 'approved') {
            if (empty($order['paid_at'])) {
                $updateData['paid_at'] = date('Y-m-d H:i:s');
            }
            if (($order['status'] ?? 'pending') === 'pending') {
                $updateData['status'] = 'confirmed';
            }
        }

        return (bool) $this->update($orderId, $updateData);
    }
}
