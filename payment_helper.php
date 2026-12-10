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
 * Kunin ang relative URL ng active QR code image (custom upload o default barangaygo/gcash-qr.jpg).
 */
function get_qr_image_url(array $settings): string {
    $qr_file = trim((string)($settings["qr_image"] ?? ""));
    if ($qr_file !== "" && file_exists(__DIR__ . "/uploads/" . $qr_file)) {
        return "uploads/" . $qr_file;
    }
    if (file_exists(__DIR__ . "/barangaygo/gcash-qr.jpg")) {
        return "barangaygo/gcash-qr.jpg";
    }
    return "";
}

/**
 * Ipakita ang paunawa ng fee sa Request Form (Approve muna bago magbayad).
 */
function render_fee_notice_box(array $settings, string $service_key, string $service_name): void {
    $fee = get_service_fee($settings, $service_key);
    ?>
    <p class="form-section">Processing Fee Notice</p>
    <div style="
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 14px 16px;
        margin-bottom: 18px;
        font-family: 'Verdana', Geneva, Tahoma, sans-serif;
    ">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
            <div>
                <div style="font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">
                    Document Fee
                </div>
                <div style="font-size: 0.88rem; font-weight: 700; color: #0f172a; margin-top: 2px;">
                    <?= htmlspecialchars($service_name, ENT_QUOTES); ?>
                </div>
            </div>
            <?php if ($fee > 0): ?>
                <div style="font-size: 1.15rem; font-weight: 800; color: var(--accent, #7c3aed);">
                    &#8369;<?= number_format($fee, 2); ?>
                </div>
            <?php else: ?>
                <span style="display: inline-block; padding: 4px 12px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: 0.76rem; font-weight: 700;">
                    FREE (&#8369;0.00)
                </span>
            <?php endif; ?>
        </div>
        <p style="margin: 10px 0 0; font-size: 0.78rem; color: #475569; line-height: 1.5; border-top: 1px solid #e2e8f0; padding-top: 10px;">
            <?php if ($fee > 0): ?>
                <strong>Pay only after approval:</strong> No payment is required right now. Once the barangay approves your request, the <strong>GCash QR code</strong> and receipt upload will appear in <strong>My Requests</strong>.
            <?php else: ?>
                No payment is required for this document.
            <?php endif; ?>
        </p>
    </div>
    <?php
}

/**
 * Ipakita ang GCash QR Payment at Receipt Upload box sa My Requests kapag Approved na ng Admin.
 */
function render_approved_qr_payment_box(array $settings, int $request_id, float $fee, string $service_name): void {
    $qr_url       = get_qr_image_url($settings);
    $has_qr       = ($qr_url !== "");
    $method       = trim((string)($settings["payment_method"] ?? "GCash (InstaPay QR)"));
    $acct_name    = trim((string)($settings["account_name"] ?? ""));
    $acct_num     = trim((string)($settings["account_number"] ?? ""));
    $instructions = trim((string)($settings["instructions"] ?? ""));
    $input_id     = "payment_receipt_" . $request_id;
    $preview_id   = "receipt_preview_" . $request_id;
    $box_id       = "qr_payment_box_" . $request_id;
    ?>
    <div id="<?= $box_id; ?>" style="
        margin-top: 14px;
        padding: 18px;
        background: #f8fafc;
        border: 2px solid var(--accent, #7c3aed);
        border-radius: 10px;
        text-align: center;
        font-family: 'Verdana', Geneva, Tahoma, sans-serif;
    ">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid #cbd5e1; text-align: left;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--accent, #7c3aed);">
                    Approved &middot; Payment Required
                </div>
                <div style="font-size: 0.92rem; font-weight: 700; color: #0f172a; margin-top: 2px;">
                    Pay via <?= htmlspecialchars($method ?: "GCash QR", ENT_QUOTES); ?>
                </div>
            </div>
            <div style="font-size: 1.25rem; font-weight: 800; color: var(--accent, #7c3aed);">
                &#8369;<?= number_format($fee, 2); ?>
            </div>
        </div>

        <?php if ($has_qr): ?>
            <div style="margin: 10px auto 12px;">
                <a href="<?= htmlspecialchars($qr_url, ENT_QUOTES); ?>" target="_blank" title="Click to enlarge QR Code" style="display: inline-block;">
                    <img src="<?= htmlspecialchars($qr_url, ENT_QUOTES); ?>"
                         alt="GCash Payment QR Code"
                         style="width: 220px; max-width: 100%; height: auto; border-radius: 12px; border: 2px solid #cbd5e1; background: #ffffff; padding: 6px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                </a>
                <div style="font-size: 0.72rem; color: #64748b; margin-top: 4px;">
                    Click QR code to enlarge
                </div>
            </div>
        <?php else: ?>
            <div style="padding: 16px; margin: 10px auto 12px; background: #ffffff; border: 1px dashed #94a3b8; border-radius: 8px; color: #64748b; font-size: 0.82rem; max-width: 340px;">
                QR Code not yet uploaded. Please pay at the barangay hall.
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
            <p style="margin: 6px 0 14px; font-size: 0.78rem; color: #475569; line-height: 1.5;">
                <?= nl2br(htmlspecialchars($instructions, ENT_QUOTES)); ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="my_requests.php" enctype="multipart/form-data" onsubmit="submitPaymentAjax(event, <?= $request_id; ?>, '<?= $box_id; ?>')" style="text-align: left; padding-top: 14px; border-top: 1px solid #cbd5e1;">
            <input type="hidden" name="pay_request_id" value="<?= $request_id; ?>">
            <label for="<?= $input_id; ?>" style="display: block; font-size: 0.8rem; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                Upload Payment Receipt / Screenshot (<?= htmlspecialchars($service_name, ENT_QUOTES); ?>)
            </label>
            <input type="file"
                   id="<?= $input_id; ?>"
                   name="payment_receipt"
                   accept="image/jpeg,image/png,image/webp"
                   required
                   onchange="(function(inp,imgId){var img=document.getElementById(imgId);if(inp.files&&inp.files[0]){var r=new FileReader();r.onload=function(e){img.src=e.target.result;img.style.display='block';};r.readAsDataURL(inp.files[0]);}else{img.style.display='none';}})(this,'<?= $preview_id; ?>')"
                   style="width: 100%; font-family: 'Verdana', Geneva, Tahoma, sans-serif; font-size: 0.82rem; background: #fff; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;">
            <p class="hint" style="margin: 4px 0 8px;">JPG, PNG or WebP · up to 5 MB.</p>
            <img id="<?= $preview_id; ?>" src="" alt="Receipt Preview" style="display: none; max-width: 160px; margin-bottom: 10px; border-radius: 8px; border: 1px solid #cbd5e1;">
            <button type="submit" class="btn btn-ok" style="height: 38px; padding: 0 18px; font-size: 0.82rem; font-weight: 700; font-family: 'Verdana', Geneva, Tahoma, sans-serif;">
                Submit Payment Receipt
            </button>
        </form>
    </div>
    <script>
    if (!window.__submitPaymentAjaxDefined) {
        window.__submitPaymentAjaxDefined = true;
        function submitPaymentAjax(e, reqId, boxId) {
            e.preventDefault();
            var form = e.target;
            var fd = new FormData(form);
            fd.append('ajax', '1');
            var btn = form.querySelector('button[type="submit"]');
            var origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Submitting...';

            fetch('my_requests.php', {
                method: 'POST',
                body: fd
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.ok) {
                    var box = document.getElementById(boxId);
                    if (box) {
                        box.innerHTML = '<div style="padding: 20px; background: #ecfdf5; border: 1px solid #10b981; border-radius: 8px; color: #065f46; text-align: center;">' +
                            '<strong>✅ Payment receipt submitted successfully!</strong><br>' +
                            '<p style="margin: 6px 0 10px; font-size: 0.82rem;">Your payment is now <strong>For Verification</strong> by the barangay.</p>' +
                            '<a href="uploads/' + (data.receipt_file || '') + '" target="_blank" class="btn" style="display: inline-block; padding: 6px 14px; background: #10b981; color: #fff; text-decoration: none; border-radius: 6px; font-size: 0.8rem;">View Uploaded Receipt</a>' +
                            '</div>';
                    }
                } else {
                    alert('Error: ' + (data.error || 'Unable to submit receipt'));
                    btn.disabled = false;
                    btn.textContent = origText;
                }
            })
            .catch(function(err) {
                alert('Error submitting payment receipt.');
                btn.disabled = false;
                btn.textContent = origText;
            });
        }
    }
    </script>
    <?php
}
