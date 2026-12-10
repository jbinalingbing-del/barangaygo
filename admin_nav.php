<?php
// Shared admin navigation bar with robust, self-contained mobile/desktop styling
$active_admin_nav = $active_admin_nav ?? '';
?>
<nav class="frame-nav admin-nav-bar">
    <a href="admin_dashboard.php" class="brand">
        <img src="barangaygo/community-connect-logo.png" alt="BarangayGo Logo" class="brand-nav-logo">
        <span>BarangayGo Admin</span>
    </a>
    <button type="button" class="nav-toggle-btn" id="admNavToggle" aria-label="Toggle navigation">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
    </button>
    <div class="nav-links" id="admNavLinks">
        <a href="admin_dashboard.php"<?= $active_admin_nav === 'dashboard' ? ' class="active"' : ''; ?>>Dashboard</a>
        <a href="admin_residents.php"<?= $active_admin_nav === 'residents' ? ' class="active"' : ''; ?>>Residents</a>
        <a href="admin_history.php"<?= $active_admin_nav === 'history' ? ' class="active"' : ''; ?>>All Requests</a>
        <a href="admin_payment.php"<?= $active_admin_nav === 'payment' ? ' class="active"' : ''; ?>>Payment QR</a>
        <a href="admin_logout.php" style="color: #b91c1c; font-weight: 700;">Logout</a>
    </div>
</nav>

<style>
.admin-nav-bar {
    display: flex !important;
    flex-direction: row !important;
    align-items: center !important;
    justify-content: space-between !important;
    background: var(--box, #ffffff) !important;
    border: 1px solid var(--border, #e5e5e7) !important;
    border-radius: var(--radius-lg, 10px) !important;
    padding: 14px 20px !important;
    margin-bottom: 24px !important;
    font-family: 'Verdana', Geneva, Tahoma, sans-serif !important;
    position: relative !important;
    z-index: 100 !important;
    flex-wrap: nowrap !important;
}
.admin-nav-bar .brand {
    display: inline-flex !important;
    flex-direction: row !important;
    align-items: center !important;
    gap: 10px !important;
    text-decoration: none !important;
    color: var(--text, #111111) !important;
    font-weight: 800 !important;
    font-size: 1rem !important;
    white-space: nowrap !important;
    flex: 1 !important;
    min-width: 0 !important;
}
.admin-nav-bar .brand-nav-logo {
    height: 38px !important;
    width: auto !important;
    object-fit: contain !important;
    flex-shrink: 0 !important;
    display: block !important;
}
.admin-nav-bar .nav-toggle-btn {
    display: none !important;
    background: #f1f5f9 !important;
    border: 1px solid #cbd5e1 !important;
    border-radius: 8px !important;
    width: 40px !important;
    height: 40px !important;
    min-width: 40px !important;
    min-height: 40px !important;
    align-items: center !important;
    justify-content: center !important;
    cursor: pointer !important;
    color: #0f172a !important;
    padding: 0 !important;
    flex-shrink: 0 !important;
}
.admin-nav-bar .nav-links {
    display: flex !important;
    flex-direction: row !important;
    align-items: center !important;
    gap: 16px !important;
    white-space: nowrap !important;
}
.admin-nav-bar .nav-links a {
    color: var(--text-soft, #6b6b73) !important;
    text-decoration: none !important;
    font-weight: 600 !important;
    font-size: 0.9rem !important;
    padding: 6px 10px !important;
    border-radius: 6px !important;
    white-space: nowrap !important;
}
.admin-nav-bar .nav-links a:hover,
.admin-nav-bar .nav-links a.active {
    color: var(--focus, #7c5cff) !important;
    font-weight: 700 !important;
}

@media (max-width: 850px) {
    .admin-nav-bar {
        flex-wrap: wrap !important;
        padding: 12px 16px !important;
    }
    .admin-nav-bar .brand span {
        font-size: 0.85rem !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
    }
    .admin-nav-bar .brand-nav-logo {
        height: 32px !important;
    }
    .admin-nav-bar .nav-toggle-btn {
        display: flex !important;
    }
    .admin-nav-bar .nav-links {
        display: none !important;
        width: 100% !important;
        flex-direction: column !important;
        gap: 6px !important;
        margin-top: 12px !important;
        padding-top: 12px !important;
        border-top: 1px solid var(--border, #e5e5e7) !important;
        white-space: normal !important;
    }
    .admin-nav-bar .nav-links.open {
        display: flex !important;
    }
    .admin-nav-bar .nav-links a {
        width: 100% !important;
        padding: 10px 12px !important;
    }
}
</style>

<script>
document.addEventListener("DOMContentLoaded", function() {
    var toggleBtn = document.getElementById("admNavToggle");
    var navLinks = document.getElementById("admNavLinks");
    if (toggleBtn && navLinks) {
        toggleBtn.addEventListener("click", function(e) {
            e.preventDefault();
            e.stopPropagation();
            navLinks.classList.toggle("open");
        });
        document.addEventListener("click", function(e) {
            if (!navLinks.contains(e.target) && !toggleBtn.contains(e.target)) {
                navLinks.classList.remove("open");
            }
        });
    }
});
</script>
