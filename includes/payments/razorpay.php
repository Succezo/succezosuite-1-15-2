<?php
/**
 * Razorpay Gateway
 * Docs: https://razorpay.com/docs/
 */
class RazorpayGateway
{
    private $keyId;
    private $keySecret;
    private $baseUrl;

    public function __construct($keyId, $keySecret, $baseUrl = 'https://api.razorpay.com/v1')
    {
        $this->keyId = $keyId;
        $this->keySecret = $keySecret;
        $this->baseUrl = $baseUrl;
    }

    public function createOrder($amount, $currency = 'INR', $receipt = '', $notes = [])
    {
        $payload = [
            'amount' => (int)($amount * 100),
            'currency' => $currency,
            'receipt' => $receipt ?: 'ord_' . bin2hex(random_bytes(8)),
            'payment_capture' => 1,
            'notes' => $notes
        ];
        return $this->request('POST', '/orders', $payload);
    }

    public function capturePayment($paymentId, $amount)
    {
        return $this->request('POST', '/payments/' . $paymentId . '/capture', [
            'amount' => (int)($amount * 100),
            'currency' => 'INR'
        ]);
    }

    public function refundPayment($paymentId, $amount = null, $receipt = '')
    {
        $payload = $amount ? ['amount' => (int)($amount * 100)] : [];
        if ($receipt !== '') $payload['receipt'] = $receipt;
        return $this->request('POST', '/payments/' . $paymentId . '/refund', $payload);
    }

    public function verifyWebhook($body, $signature, $webhookSecret)
    {
        if ($webhookSecret === '' || !is_string($signature)) return false;
        $expected = hash_hmac('sha256', $body, $webhookSecret);
        return hash_equals($expected, $signature);
    }

    public function parseWebhook($body)
    {
        return json_decode($body, true);
    }

    public function getPayment($paymentId)
    {
        return $this->request('GET', '/payments/' . $paymentId);
    }

    private function request($method, $path, $data = [])
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);
        $payload = json_encode($data);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Basic ' . base64_encode($this->keyId . ':' . $this->keySecret)
            ]
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }

        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if ($response === false || $code < 200 || $code >= 300) throw new RuntimeException('Razorpay request failed');
        $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new RuntimeException('Invalid Razorpay response');
        return $decoded;
    }
}
