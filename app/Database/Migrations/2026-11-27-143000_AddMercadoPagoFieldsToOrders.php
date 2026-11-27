<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddMercadoPagoFieldsToOrders extends Migration
{
    public function up()
    {
        $fields = [];

        if (!$this->db->fieldExists('payment_method', 'orders')) {
            $fields['payment_method'] = [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'whatsapp',
                'after'      => 'status',
            ];
        }

        if (!$this->db->fieldExists('payment_status', 'orders')) {
            $fields['payment_status'] = [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'pending',
                'after'      => 'payment_method',
            ];
        }

        if (!$this->db->fieldExists('mp_preference_id', 'orders')) {
            $fields['mp_preference_id'] = [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
                'after'      => 'payment_status',
            ];
        }

        if (!$this->db->fieldExists('mp_payment_id', 'orders')) {
            $fields['mp_payment_id'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'after'      => 'mp_preference_id',
            ];
        }

        if (!$this->db->fieldExists('mp_merchant_order_id', 'orders')) {
            $fields['mp_merchant_order_id'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'after'      => 'mp_payment_id',
            ];
        }

        if (!$this->db->fieldExists('paid_at', 'orders')) {
            $fields['paid_at'] = [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'mp_merchant_order_id',
            ];
        }

        if (!empty($fields)) {
            $this->forge->addColumn('orders', $fields);
        }
    }

    public function down()
    {
        $columns = [
            'payment_method',
            'payment_status',
            'mp_preference_id',
            'mp_payment_id',
            'mp_merchant_order_id',
            'paid_at',
        ];

        foreach ($columns as $col) {
            if ($this->db->fieldExists($col, 'orders')) {
                $this->forge->dropColumn('orders', $col);
            }
        }
    }
}
