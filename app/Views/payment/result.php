<?= view('templates/header') ?>

<?php
  $outcome = $outcome ?? 'pending';
  $configMap = [
    'approved' => [
      'icon'     => 'fa-check-circle',
      'color'    => '#27ae60',
      'bg'       => '#e9f7ef',
      'border'   => '#a9dfbf',
      'badge'    => 'Pago Aprobado',
      'title'    => '¡Gracias por tu compra!',
      'subtitle' => 'Recibimos tu pago por Mercado Pago correctamente. Ya comenzamos a preparar tu pedido.',
    ],
    'pending' => [
      'icon'     => 'fa-clock',
      'color'    => '#d35400',
      'bg'       => '#fef5e7',
      'border'   => '#f8c471',
      'badge'    => 'Pago en Proceso',
      'title'    => 'Tu pago está pendiente de acreditación',
      'subtitle' => 'Apenas Mercado Pago nos confirme la acreditación, el estado de tu pedido se actualizará automáticamente.',
    ],
    'rejected' => [
      'icon'     => 'fa-times-circle',
      'color'    => '#c0392b',
      'bg'       => '#fdedec',
      'border'   => '#f5b7b1',
      'badge'    => 'Pago No Completado',
      'title'    => 'No se pudo procesar el pago',
      'subtitle' => 'El pago fue rechazado o cancelado. Podés reintentarlo ahora o coordinar tu pedido por WhatsApp.',
    ],
  ];
  $ui = $configMap[$outcome] ?? $configMap['pending'];
?>

<section class="payment-result-section">
  <div class="payment-result-container">
    <div class="payment-result-card">
      <div class="payment-result-hero" style="background: <?= $ui['bg'] ?>; border-bottom: 2px solid <?= $ui['border'] ?>;">
        <div class="payment-result-icon" style="color: <?= $ui['color'] ?>;">
          <i class="fas <?= $ui['icon'] ?>"></i>
        </div>
        <span class="payment-status-pill" style="background: <?= $ui['color'] ?>; color: #fff;">
          <?= esc($ui['badge']) ?>
        </span>
        <h1><?= esc($ui['title']) ?></h1>
        <p><?= esc($ui['subtitle']) ?></p>
      </div>

      <div class="payment-result-body">
        <?php if (!empty($order)): ?>
          <div class="payment-meta-grid">
            <div class="payment-meta-item">
              <span>N° de Pedido</span>
              <strong>#<?= esc($order['id']) ?></strong>
            </div>
            <div class="payment-meta-item">
              <span>Total</span>
              <strong style="color: var(--rojo);">$ <?= number_format((float) $order['total'], 0, ',', '.') ?></strong>
            </div>
            <?php if (!empty($paymentId) || !empty($order['mp_payment_id'])): ?>
              <div class="payment-meta-item">
                <span>Operación Mercado Pago</span>
                <strong>#<?= esc($paymentId ?: $order['mp_payment_id']) ?></strong>
              </div>
            <?php endif; ?>
            <div class="payment-meta-item">
              <span>Cliente</span>
              <strong><?= esc($order['customer_name']) ?></strong>
            </div>
          </div>

          <div class="payment-items-box">
            <h3><i class="fas fa-drumstick-bite"></i> Detalle de tu pedido</h3>
            <?php if (!empty($order['items'])): ?>
              <table class="payment-items-table">
                <thead>
                  <tr>
                    <th>Producto</th>
                    <th style="text-align: center;">Cant.</th>
                    <th style="text-align: right;">Subtotal</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($order['items'] as $item): ?>
                    <tr>
                      <td><?= esc($item['product_name'] ?? ('Producto #' . $item['product_id'])) ?></td>
                      <td style="text-align: center;"><?= (int) $item['quantity'] ?></td>
                      <td style="text-align: right; font-weight: 700;">$ <?= number_format((float) $item['subtotal'], 0, ',', '.') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php elseif (!empty($order['items_summary'])): ?>
              <pre style="white-space: pre-wrap; font-family: inherit; margin: 0; color: var(--gris-osc);"><?= esc($order['items_summary']) ?></pre>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <p style="text-align: center; color: var(--gris-med); margin-bottom: 1.5rem;">
            Estado informado por Mercado Pago: <strong><?= esc($verifiedStatus ?? $outcome) ?></strong>
            <?php if (!empty($paymentId)): ?>
              · Operación <strong>#<?= esc($paymentId) ?></strong>
            <?php endif; ?>
          </p>
        <?php endif; ?>

        <div class="payment-result-actions">
          <?php if ($outcome === 'rejected' && !empty($order)): ?>
            <a href="<?= base_url('mercadopago/pagar/' . $order['id']) ?>" class="btn btn-mercadopago">
              <i class="fas fa-redo"></i> Reintentar Pago con Mercado Pago
            </a>
          <?php endif; ?>

          <?php if (!empty($order)): ?>
            <?php
              $statusLabelWa = $outcome === 'approved' ? 'PAGADO por Mercado Pago' : ($outcome === 'pending' ? 'con pago PENDIENTE en Mercado Pago' : 'con pago a coordinar');
              $waMsg = "Hola! Realicé el Pedido #{$order['id']} ({$statusLabelWa}) a nombre de {$order['customer_name']} por $ " . number_format((float) $order['total'], 0, ',', '.') . ".";
              if (!empty($paymentId ?: ($order['mp_payment_id'] ?? ''))) {
                $waMsg .= " Operación MP #" . ($paymentId ?: $order['mp_payment_id']) . ".";
              }
            ?>
            <a href="https://wa.me/5493571523376?text=<?= urlencode($waMsg) ?>" target="_blank" class="btn btn-whatsapp">
              <i class="fab fa-whatsapp"></i> Avisar por WhatsApp
            </a>
          <?php endif; ?>

          <?php if (session()->get('isLoggedIn')): ?>
            <a href="<?= base_url('mis-pedidos') ?>" class="btn btn-primary">
              <i class="fas fa-receipt"></i> Ver Mis Pedidos
            </a>
          <?php endif; ?>

          <a href="<?= base_url('/#productos') ?>" class="btn btn-outline-light">
            <i class="fas fa-store"></i> Volver a la Tienda
          </a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if ($outcome === 'approved' || $outcome === 'pending'): ?>
<script>
  // Vaciar carrito local una vez confirmado o enviado el pago online
  try {
    localStorage.removeItem('boutique_cart');
    if (typeof cart !== 'undefined') {
      cart = [];
    }
    if (typeof updateCartUI === 'function') {
      document.addEventListener('DOMContentLoaded', () => updateCartUI());
    }
  } catch (e) {}
</script>
<?php endif; ?>

<?= view('templates/footer') ?>
