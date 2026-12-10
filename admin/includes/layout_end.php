<?php
/**
 * EasyRide Clubs SaaS — Shared Superadmin Layout Footer & Global Dunning Modal
 */
?>
    </div>
  </main>

  <!-- Global Dunning Automation Results Modal (Triggered from Topbar) -->
  <div id="dunningModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.85); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.3); border-radius:16px; width:100%; max-width:680px; max-height:90vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 25px 60px rgba(0,0,0,0.7);">
      <div style="padding:18px 24px; border-bottom:1px solid rgba(255,255,255,0.08); display:flex; justify-content:space-between; align-items:center; background:#10131a;">
        <div style="display:flex; align-items:center; gap:10px;">
          <span style="font-size:1.4rem;">⚡</span>
          <h3 style="margin:0; font-family:'Outfit',sans-serif; color:#f2b134; font-size:1.2rem;">Dunning &amp; Grace Period Engine Report</h3>
        </div>
        <button type="button" onclick="closeDunningModal()" style="background:none; border:none; color:var(--text-muted); font-size:1.5rem; cursor:pointer;">&times;</button>
      </div>

      <div style="padding:24px; overflow-y:auto; flex:1;">
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; margin-bottom:20px;">
          <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.06); padding:12px; border-radius:10px; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase;">Evaluated</div>
            <div id="dunningEvaluated" style="font-size:1.4rem; font-weight:bold; color:var(--text-main);">0</div>
          </div>
          <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.06); padding:12px; border-radius:10px; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase;">In Grace</div>
            <div id="dunningGrace" style="font-size:1.4rem; font-weight:bold; color:var(--warning);">0</div>
          </div>
          <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.06); padding:12px; border-radius:10px; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase;">Suspended</div>
            <div id="dunningSuspended" style="font-size:1.4rem; font-weight:bold; color:#ef4444;">0</div>
          </div>
        </div>

        <div style="font-size:0.8rem; color:var(--text-dim); margin-bottom:8px;">Execution Timestamp: <span id="dunningTime" style="color:var(--text-main); font-weight:600;">-</span></div>
        <div style="font-size:0.8rem; font-weight:600; color:var(--accent-amber); margin-bottom:6px;">Daemon Console Output:</div>
        <pre id="dunningLogs" style="background:#080a0d; border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:14px; font-family:'Courier New', monospace; font-size:0.82rem; color:#10b981; line-height:1.5; max-height:260px; overflow-y:auto; white-space:pre-wrap; margin:0;"></pre>
      </div>

      <div style="padding:14px 24px; border-top:1px solid rgba(255,255,255,0.08); background:#10131a; display:flex; justify-content:flex-end;">
        <button type="button" class="btn-admin btn-admin-primary" onclick="closeDunningModal()">Close &amp; Refresh Page</button>
      </div>
    </div>
  </div>

  <script src="js/admin.js?v=<?= @filemtime(__DIR__ . '/../js/admin.js') ?: '1' ?>"></script>
  <?= $extraFooterHtml ?? '' ?>
</body>
</html>
