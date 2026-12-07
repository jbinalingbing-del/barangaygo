<?php
// =============================================================================
// payment_helper.php — QR Payment & Document Fee Helpers para sa BarangayGo
// =============================================================================

/**
 * Kunin ang current QR payment settings at document fees mula sa database.
 */
function get_payment_settings($pdo = null, $conn = null): array {
    $defaults = [
        "id"                           => 1,
        "qr_image"                     => "",
        "payment_method"               => "GCash (InstaPay QR)",
        "account_name"                 => "BarangayGo GCash",
        "account_number"               => "",
        "instructions"                 => "Scan the GCash QR code using your GCash, Maya, or any QR Ph banking app to pay the document fee.",
        "fee_barangay_clearance"       => 50.00,
        "fee_certificate_of_residency" => 50.00,
        "fee_certificate_of_indigency" => 50.00,
        "fee_business_clearance"       => 200.00,
    ];

    try {
        $row = null;
        if ($pdo) {
            $stmt = $pdo->query("SELECT * FROM payment_settings WHERE id = 1 LIMIT 1");
            if ($stmt) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        } elseif ($conn) {
            $res = @mysqli_query($conn, "SELECT * FROM payment_settings WHERE id = 1 LIMIT 1");
            if ($res) {
                $row = mysqli_fetch_assoc($res);
            }
        }
        if (is_array($row)) {
            return array_merge($defaults, $row);
        }
    } catch (Exception $e) {
        // Fallback sa defaults
    }
    return $defaults;
}

/**
 * Kunin ang nakatakdang fee (₱) para sa napiling serbisyo.
 */
function get_service_fee(array $settings, string $service_key): float {
    $map = [
        "barangay_clearance"       => "fee_barangay_clearance",
        "certificate_of_residency" => "fee_certificate_of_residency",
        "certificate_of_indigency" => "fee_certificate_of_indigency",
        "business_clearance"       => "fee_business_clearance",
    ];
    $col = $map[$service_key] ?? "";
    if ($col === "" || !isset($settings[$col])) {
        return 0.0;
    }
    return max(0.0, (float)$settings[$col]);
}

/**
 * Kunin ang relative URL ng active QR code image (custom upload o default assets/gcash-qr.jpg).
 */
function get_qr_image_url(array $settings): string {
    $qr_file = trim((string)($settings["qr_image"] ?? ""));
    if ($qr_file !== "" && file_exists(__DIR__ . "/uploads/" . $qr_file)) {
        return "uploads/" . $qr_file;
    }
    if (file_exists(__DIR__ . "/assets/gcash-qr.jpg")) {
        return "assets/gcash-qr.jpg";
    }
    return "";
}

/**
 * I-upload ang payment receipt screenshot kung may bayad ang serbisyo.
 * Nagbabalik ng [bool $ok, string $filename_or_error].
 */
function save_payment_receipt_if_needed(float $service_fee): array {
    if ($service_fee <= 0) {
        return [true, ""];
    }
    return save_upload("payment_receipt", "Payment Receipt", true);
}

/**
 * Ipakita ang QR Payment section at Receipt upload sa loob ng request form.
 */
function render_request_qr_box(array $settings, string $service_key, string $service_name): void {
    $fee          = get_service_fee($settings, $service_key);
    $qr_url       = get_qr_image_url($settings);
    $has_qr       = ($qr_url !== "");
    $method       = trim((string)($settings["payment_method"] ?? "GCash (InstaPay QR)"));
    $acct_name    = trim((string)($settings["account_name"] ?? ""));
    $acct_num     = trim((string)($settings["account_number"] ?? ""));
    $instructions = trim((string)($settings["instructions"] ?? ""));
    ?>
    <p class="form-section">Payment Information (QR Code)</p>
    <div style="
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 18px;
        margin-bottom: 18px;
        text-align: center;
        font-family: 'Verdana', Geneva, Tahoma, sans-serif;
    ">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid #e2e8f0; text-align: left;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">
                    Document Fee
                </div>
                <div style="font-size: 0.9rem; font-weight: 700; color: #0f172a; margin-top: 2px;">
                    <?= htmlspecialchars($service_name, ENT_QUOTES); ?>
                </div>
            </div>
            <?php if ($fee > 0): ?>
                <div style="font-size: 1.25rem; font-weight: 800; color: var(--accent, #7c3aed);">
                    &#8369;<?= number_format($fee, 2); ?>
                </div>
            <?php else: ?>
                <span style="display: inline-block; padding: 5px 14px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: 0.78rem; font-weight: 700;">
                    FREE (&#8369;0.00)
                </span>
            <?php endif; ?>
        </div>

        <?php if ($fee <= 0): ?>
            <p style="margin: 4px 0; font-size: 0.84rem; color: #166534; font-weight: 600;">
                No payment required for this document. You may proceed to submit your request.
            </p>
        <?php else: ?>
            <?php if ($method !== ""): ?>
                <div style="font-size: 0.82rem; font-weight: 700; color: #0f172a; margin-bottom: 10px;">
                    <?= htmlspecialchars($method, ENT_QUOTES); ?>
                </div>
            <?php endif; ?>

            <?php if ($has_qr): ?>
                <div style="margin: 10px auto 12px;">
                    <a href="<?= htmlspecialchars($qr_url, ENT_QUOTES); ?>" target="_blank" title="Click to enlarge QR Code" style="display: inline-block;">
                        <img src="<?= htmlspecialchars($qr_url, ENT_QUOTES); ?>"
                             alt="GCash Payment QR Code"
                             style="width: 240px; max-width: 100%; height: auto; border-radius: 12px; border: 2px solid #cbd5e1; background: #ffffff; padding: 6px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    </a>
                    <div style="font-size: 0.72rem; color: #64748b; margin-top: 4px;">
                        Click QR code to enlarge
                    </div>
                </div>
            <?php else: ?>
                <div style="padding: 20px 14px; margin: 10px auto 12px; background: #ffffff; border: 1px dashed #94a3b8; border-radius: 8px; color: #64748b; font-size: 0.82rem; max-width: 320px;">
                    QR Code has not been uploaded by the barangay admin yet. Please pay at the barangay hall upon claiming.
                </div>
            <?php endif; ?>

            <?php if ($acct_name !== "" || $acct_num !== ""): ?>
                <div style="font-size: 0.82rem; color: #334155; margin-bottom: 8px;">
                    <?php if ($acct_name !== ""): ?>
                        <div><strong>Account Name:</strong> <?= htmlspecialchars($acct_name, ENT_QUOTES); ?></div>
                    <?php endif; ?>
                    <?php if ($acct_num !== ""): ?>
                        <div style="margin-top: 2px;"><strong>Account No.:</strong> <?= htmlspecialchars($acct_num, ENT_QUOTES); ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($instructions !== ""): ?>
                <p style="margin: 8px 0 0; font-size: 0.78rem; color: #475569; line-height: 1.5;">
                    <?= nl2br(htmlspecialchars($instructions, ENT_QUOTES)); ?>
                </p>
            <?php endif; ?>

            <div class="field" style="text-align: left; margin: 16px 0 4px; padding-top: 14px; border-top: 1px solid #e2e8f0;">
                <label for="payment_receipt" style="font-weight: 700; color: #0f172a;">Upload Payment Receipt / Screenshot</label>
                <input type="file" id="payment_receipt" name="payment_receipt" accept="image/jpeg,image/png,image/webp" required>
                <span class="field-error" id="err-payment_receipt"></span>
                <p class="hint">Upload a screenshot of your GCash / bank payment receipt as proof (JPG, PNG or WebP, up to 5 MB).</p>
                <img id="receiptPreview" src="" alt="Receipt Preview" style="display: none; max-width: 180px; margin-top: 8px; border-radius: 8px; border: 1px solid #cbd5e1;">
            </div>
            <script>
            (function () {
                var rInput = document.getElementById('payment_receipt');
                var rImg   = document.getElementById('receiptPreview');
                if (rInput && rImg) {
                    rInput.addEventListener('change', function () {
                        if (this.files && this.files[0]) {
                            var reader = new FileReader();
                            reader.onload = function (ev) {
                                rImg.src = ev.target.result;
                                rImg.style.display = 'block';
                            };
                            reader.readAsDataURL(this.files[0]);
                        } else {
                            rImg.style.display = 'none';
                        }
                    });
                }
            })();
            </script>
        <?php endif; ?>
    </div>
    <?php
}
