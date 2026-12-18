<?php
/**
 * Backward-compatible Razorpay webhook URL.
 * Keep all signature, replay, capture, and order checks in the canonical handler.
 */
require __DIR__ . '/../webhooks/razorpay.php';
