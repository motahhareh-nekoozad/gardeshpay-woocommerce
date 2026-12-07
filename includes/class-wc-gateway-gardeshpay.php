<?php
/**
 * WooCommerce payment gateway — GardeshPay.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_Gateway_GardeshPay extends WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = 'gardeshpay';
        $this->method_title = 'GardeshPay';
        $this->method_description = 'پرداخت آنلاین از طریق درگاه گردش‌پی';
        $this->has_fields = false;
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option('title', 'گردش‌پی');
        $this->description = $this->get_option('description', '');
        $this->enabled = $this->get_option('enabled', 'no');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_api_gardeshpay_return', [$this, 'handle_return']);
    }

    public function init_form_fields()
    {
        $this->form_fields = [
            'enabled' => [
                'title' => 'Enable/Disable',
                'type' => 'checkbox',
                'label' => 'Enable GardeshPay',
                'default' => 'no',
            ],
            'title' => [
                'title' => 'Title',
                'type' => 'text',
                'default' => 'گردش‌پی',
            ],
            'description' => [
                'title' => 'Description',
                'type' => 'textarea',
                'default' => 'پرداخت امن از طریق درگاه گردش‌پی',
            ],
            'api_key' => [
                'title' => 'API Key',
                'type' => 'text',
                'description' => 'Portal API key (pk_…)',
            ],
            'hmac_secret' => [
                'title' => 'HMAC Secret',
                'type' => 'password',
            ],
            'base_url' => [
                'title' => 'Base URL',
                'type' => 'text',
                'description' => 'Merchant API base including /v1',
                'placeholder' => 'https://api.example.com/v1',
            ],
        ];
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            wc_add_notice('سفارش یافت نشد.', 'error');
            return ['result' => 'fail'];
        }

        try {
            $client = $this->client();
            $amount = $this->amount_rial($order);
            $payment = $client->create_payment([
                'orderRef' => (string) $order->get_id(),
                'amountRial' => $amount,
                'returnUrl' => add_query_arg([
                    'wc-api' => 'gardeshpay_return',
                    'order_id' => $order->get_id(),
                    'key' => $order->get_order_key(),
                ], home_url('/')),
                'description' => 'WooCommerce order #' . $order->get_id(),
                'customerMobile' => $order->get_billing_phone() ?: null,
                'customerFullName' => trim($order->get_formatted_billing_full_name()) ?: null,
            ]);

            $payment_id = $payment['paymentId'] ?? '';
            if ($payment_id === '') {
                throw new RuntimeException('paymentId missing in response');
            }

            $order->update_meta_data('_gardeshpay_payment_id', $payment_id);
            $order->save();

            $redirect = $payment['startPayUrl'] ?? $payment['checkoutUrl'] ?? '';
            if ($redirect === '') {
                throw new RuntimeException('checkout URL missing');
            }

            return [
                'result' => 'success',
                'redirect' => $redirect,
            ];
        } catch (Throwable $e) {
            wc_add_notice('خطا در ایجاد پرداخت: ' . $e->getMessage(), 'error');
            return ['result' => 'fail'];
        }
    }

    public function handle_return()
    {
        $order_id = absint($_GET['order_id'] ?? 0);
        $order = wc_get_order($order_id);
        if (!$order || !isset($_GET['key']) || !hash_equals($order->get_order_key(), (string) $_GET['key'])) {
            wp_die('Invalid return.');
        }

        $payment_id = (string) $order->get_meta('_gardeshpay_payment_id');
        if ($payment_id === '' && !empty($_GET['paymentId'])) {
            $payment_id = sanitize_text_field(wp_unslash($_GET['paymentId']));
            $order->update_meta_data('_gardeshpay_payment_id', $payment_id);
            $order->save();
        }

        try {
            $verified = $this->client()->verify_payment($payment_id);
            if (($verified['status'] ?? '') === 'SUCCEEDED') {
                if (!$order->is_paid()) {
                    $order->payment_complete($payment_id);
                    $order->add_order_note('GardeshPay verified: ' . $payment_id);
                }
                wp_safe_redirect($this->get_return_url($order));
                exit;
            }
            $order->update_status('failed', 'GardeshPay status: ' . ($verified['status'] ?? 'unknown'));
            wc_add_notice('پرداخت ناموفق بود.', 'error');
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        } catch (Throwable $e) {
            $order->add_order_note('GardeshPay verify error: ' . $e->getMessage());
            wc_add_notice('خطا در تأیید پرداخت.', 'error');
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        }
    }

    private function client(): GardeshPay_Client
    {
        return new GardeshPay_Client(
            (string) $this->get_option('api_key'),
            (string) $this->get_option('hmac_secret'),
            (string) $this->get_option('base_url')
        );
    }

    private function amount_rial(WC_Order $order): int
    {
        $total = (float) $order->get_total();
        $currency = strtoupper($order->get_currency());
        // IRT (toman) → Rial ×10; IRR assumed already Rials. Other currencies: see README.
        if ($currency === 'IRT' || $currency === 'TOMAN') {
            return (int) round($total * 10);
        }
        if ($currency !== 'IRR') {
            $order->add_order_note(
                'GardeshPay: currency ' . $currency . ' sent as integer Rials without conversion — configure IRR/IRT or a filter.'
            );
        }
        return (int) round($total);
    }
}
