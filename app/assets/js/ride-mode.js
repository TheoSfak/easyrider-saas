/**
 * EasyRide - Ride Mode Client Controller
 * Pure Vanilla JS + Leaflet (zero jQuery dependency)
 */
(function () {
  'use strict';

  const els = {
    shell: document.querySelector('.ride-shell'),
    map: document.getElementById('rideMap'),
    liveClock: document.getElementById('liveClock'),
    rideDuration: document.getElementById('rideDurationText'),
    connectionPill: document.getElementById('connectionPill'),
    lastPingText: document.getElementById('lastPingText'),
    readinessGrid: document.getElementById('readinessGrid'),
    readinessBadge: document.getElementById('readinessBadge'),
    daylightBadge: document.getElementById('daylightBadge'),
    healthBadge: document.getElementById('healthScoreBadge'),
    alertsList: document.getElementById('alertsList'),
    partnerAssistList: document.getElementById('partnerAssistList'),
    eventsList: document.getElementById('eventsList'),
    eventCount: document.getElementById('eventCount'),
    participantsList: document.getElementById('participantsList'),
    participantCount: document.getElementById('participantCount'),
    rideChecklist: document.getElementById('rideChecklist'),
    checklistProgress: document.getElementById('checklistProgress'),
    riderChecklistItems: document.getElementById('riderChecklistItems'),
    riderChecklistProgress: document.getElementById('riderChecklistProgress'),
    startBtn: document.getElementById('startBtn'),
    stopBtn: document.getElementById('stopBtn'),
    gpsError: document.getElementById('gpsError'),
    secureWarning: document.getElementById('secureWarning'),
    toast: document.getElementById('rideModeToast'),
    toastBody: document.getElementById('rideModeToastBody'),
  };

  function escHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function showToast(msg) {
    if (!els.toast || !els.toastBody) return;
    els.toastBody.textContent = msg;
    if (window.bootstrap && typeof window.bootstrap.Toast === 'function') {
      window.bootstrap.Toast.getOrCreateInstance(els.toast, { delay: 3000 }).show();
    }
  }

  function postForm(url, data) {
    const body = new URLSearchParams();
    body.set('csrf_token', typeof csrfTokenValue !== 'undefined' ? csrfTokenValue : '');
    Object.keys(data || {}).forEach(function (k) {
      if (data[k] !== undefined && data[k] !== null) {
        body.set(k, String(data[k]));
      }
    });
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: body.toString(),
    }).then(function (r) {
      return r.json();
    });
  }

  // ── Map Initialization ────────────────────────────────────────────────────
  let map = null;
  let routeLayer = null;
  let participantLayer = null;
  let partnerLayer = null;
  let trailLayer = null;
  let routeVisible = true;
  let lastGeo = null;
  let watchId = null;
  let wakeLock = null;
  let lastPayload = null;

  function initMap() {
    if (!els.map || typeof L === 'undefined') return;

    let initialCenter = [37.9838, 23.7275];
    let initialZoom = 7;

    map = L.map(els.map, { zoomControl: true }).setView(initialCenter, initialZoom);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    routeLayer = L.layerGroup().addTo(map);
    participantLayer = L.layerGroup().addTo(map);
    partnerLayer = L.layerGroup().addTo(map);
    trailLayer = L.layerGroup().addTo(map);

    drawRoute();
  }

  function drawRoute() {
    if (!map || !routeLayer) return;
    routeLayer.clearLayers();

    const boundsPts = [];
    const geom = typeof routeGeometry !== 'undefined' && Array.isArray(routeGeometry) ? routeGeometry : [];
    const pts = typeof routePoints !== 'undefined' && Array.isArray(routePoints) ? routePoints : [];
    const lineColor = typeof routeLineColor !== 'undefined' && routeLineColor ? routeLineColor : '#0d6efd';

    if (geom.length >= 2) {
      const latlngs = geom
        .map(function (p) { return Array.isArray(p) ? [Number(p[0]), Number(p[1])] : [Number(p.lat), Number(p.lng)]; })
        .filter(function (ll) { return Number.isFinite(ll[0]) && Number.isFinite(ll[1]); });
      if (latlngs.length >= 2) {
        L.polyline(latlngs, { color: lineColor, weight: 4, opacity: 0.85 }).addTo(routeLayer);
        latlngs.forEach(function (ll) { boundsPts.push(ll); });
      }
    } else if (pts.length >= 2) {
      const latlngs = pts
        .map(function (p) { return [Number(p.lat), Number(p.lng)]; })
        .filter(function (ll) { return Number.isFinite(ll[0]) && Number.isFinite(ll[1]); });
      if (latlngs.length >= 2) {
        L.polyline(latlngs, { color: lineColor, weight: 4, opacity: 0.85, dashArray: '6 6' }).addTo(routeLayer);
      }
    }

    pts.forEach(function (p, idx) {
      const lat = Number(p.lat);
      const lng = Number(p.lng);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
      boundsPts.push([lat, lng]);
      const marker = L.circleMarker([lat, lng], {
        radius: 7,
        color: '#ffffff',
        weight: 2,
        fillColor: idx === 0 ? '#198754' : (idx === pts.length - 1 ? '#dc3545' : lineColor),
        fillOpacity: 0.95,
      }).addTo(routeLayer);
      marker.bindPopup('<strong>' + escHtml(p.title || ('Stop ' + (idx + 1))) + '</strong>');
    });

    if (boundsPts.length > 0) {
      map.fitBounds(boundsPts, { padding: [30, 30], maxZoom: 14 });
    }
  }

  // ── Clock & Connection Pill ───────────────────────────────────────────────
  function updateClock() {
    if (els.liveClock) {
      els.liveClock.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    if (els.rideDuration && typeof missionStartMs === 'number' && missionStartMs > 0) {
      const diff = Math.floor((Date.now() - missionStartMs) / 1000);
      if (diff >= 0) {
        const hrs = Math.floor(diff / 3600);
        const mins = Math.floor((diff % 3600) / 60);
        els.rideDuration.textContent = hrs > 0 ? (hrs + 'h ' + mins + 'm') : (mins + 'm');
      }
    }
  }

  function setConnectionState(online, label) {
    if (!els.connectionPill) return;
    els.connectionPill.classList.remove('online', 'offline');
    els.connectionPill.classList.add(online ? 'online' : 'offline');
    const txt = els.connectionPill.querySelector('span:last-child');
    if (txt && label) txt.textContent = label;
  }

  // ── Live Polling & Rendering ──────────────────────────────────────────────
  function renderData(data) {
    lastPayload = data;
    setConnectionState(true, 'Live (' + escHtml(data.ts || '') + ')');

    // Readiness Grid
    const r = data.readiness || {};
    const approved = Number(r.approved || r.total_approved || 0);
    const tracking = Number(r.tracking || 0);
    const notStarted = Number(r.not_started || 0);
    const navigating = Number(r.navigating || 0);
    const stale = Number(r.stale || 0);
    const withStatus = Number(r.with_status || 0);
    const pct = approved > 0 ? Math.round(((tracking + navigating) / approved) * 100) : 100;

    if (els.readinessGrid) {
      const cells = els.readinessGrid.querySelectorAll('.metric-lite strong');
      const vals = [approved, tracking, notStarted, navigating, stale, withStatus, pct + '%'];
      cells.forEach(function (el, i) {
        if (vals[i] !== undefined) el.textContent = String(vals[i]);
      });
    }
    if (els.readinessBadge) {
      els.readinessBadge.textContent = 'Ready ' + pct + '% (' + approved + ')';
    }
    if (els.healthBadge) {
      const alertCount = (data.alerts || []).length;
      els.healthBadge.textContent = alertCount === 0 ? 'All Clear' : (alertCount + ' Alert(s)');
    }
    if (els.daylightBadge && typeof sunsetMs === 'number' && sunsetMs > 0) {
      const minsLeft = Math.round((sunsetMs - Date.now()) / 60000);
      els.daylightBadge.textContent = minsLeft > 0 ? ('Sunset ' + Math.floor(minsLeft / 60) + 'h ' + (minsLeft % 60) + 'm') : 'Night Ride';
    }

    // Alerts
    const alerts = Array.isArray(data.alerts) ? data.alerts : [];
    if (els.alertsList) {
      if (alerts.length === 0) {
        els.alertsList.textContent = 'No active alerts.';
      } else {
        els.alertsList.innerHTML = alerts.map(function (a) {
          const badge = a.severity === 'danger' ? 'bg-danger' : (a.severity === 'warning' ? 'bg-warning text-dark' : 'bg-secondary');
          return '<div class="d-flex justify-content-between align-items-center py-1 border-bottom">'
            + '<span><span class="badge ' + badge + ' me-1">' + escHtml(a.type) + '</span>' + escHtml(a.message) + '</span>'
            + '</div>';
        }).join('');
      }
    }

    // Nearby Partners
    const assists = Array.isArray(data.partner_assists) ? data.partner_assists : [];
    if (els.partnerAssistList) {
      if (assists.length === 0) {
        els.partnerAssistList.textContent = 'No partner assistance triggered.';
      } else {
        els.partnerAssistList.innerHTML = assists.map(function (pa) {
          const names = (pa.partners || []).map(function (pt) { return escHtml(pt.name); }).join(', ');
          return '<div class="py-1 border-bottom"><strong>' + escHtml(pa.name) + ':</strong> ' + names + '</div>';
        }).join('');
      }
    }

    // Events
    const events = Array.isArray(data.events) ? data.events : [];
    if (els.eventCount) els.eventCount.textContent = String(events.length);
    if (els.eventsList) {
      if (events.length === 0) {
        els.eventsList.textContent = 'No route events recorded.';
      } else {
        els.eventsList.innerHTML = events.map(function (ev) {
          const badge = ev.severity === 'danger' ? 'bg-danger' : (ev.severity === 'warning' ? 'bg-warning text-dark' : 'bg-info text-dark');
          const resBtn = (!ev.is_resolved && data.can_resolve_events)
            ? ' <button type="button" class="btn btn-xs btn-outline-success py-0 px-1 ms-1 resolve-event-btn" data-event-id="' + ev.id + '">✓</button>'
            : (ev.is_resolved ? ' <span class="badge bg-success-subtle text-success">Resolved</span>' : '');
          return '<div class="py-1 border-bottom">'
            + '<span class="badge ' + badge + ' me-1">' + escHtml(ev.created_at) + '</span>'
            + '<strong>' + escHtml(ev.title) + '</strong> — ' + escHtml(ev.message) + resBtn
            + '</div>';
        }).join('');
      }
    }

    // Participants + Map Pins
    const participants = Array.isArray(data.participants) ? data.participants : [];
    if (els.participantCount) els.participantCount.textContent = String(participants.length);
    if (participantLayer) participantLayer.clearLayers();

    if (els.participantsList) {
      if (participants.length === 0) {
        els.participantsList.textContent = 'No GPS-enabled riders assigned yet.';
      } else {
        els.participantsList.innerHTML = participants.map(function (p) {
          const pingInfo = p.last_ping_at ? ('Last ping: ' + escHtml(p.last_ping_at)) : 'No GPS signal';
          const statusTxt = p.status_label ? (' · <span style="color:' + escHtml(p.status_color || '#0d6efd') + '">' + escHtml(p.status_label) + '</span>') : '';
          return '<div class="d-flex justify-content-between align-items-center py-1 border-bottom">'
            + '<div><strong>' + escHtml(p.name) + '</strong>' + statusTxt + '<div class="small text-muted">' + pingInfo + '</div></div>'
            + (p.lat && p.lng ? '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 focus-rider-btn" data-lat="' + p.lat + '" data-lng="' + p.lng + '"><i class="bi bi-crosshair"></i></button>' : '')
            + '</div>';
        }).join('');
      }
    }

    if (participantLayer && map) {
      participants.forEach(function (p) {
        if (typeof p.lat === 'number' && typeof p.lng === 'number') {
          const m = L.circleMarker([p.lat, p.lng], {
            radius: 8,
            color: '#fff',
            weight: 2,
            fillColor: p.status_color || '#0d6efd',
            fillOpacity: 0.95,
          }).addTo(participantLayer);
          m.bindPopup('<strong>' + escHtml(p.name) + '</strong><br>' + escHtml(p.status_label || 'Active') + (p.last_ping_at ? '<br>' + escHtml(p.last_ping_at) : ''));
        }
      });
    }

    // Partner pins
    if (partnerLayer && map) {
      partnerLayer.clearLayers();
      (data.partner_pins || []).forEach(function (pt) {
        if (pt.lat && pt.lng) {
          L.marker([Number(pt.lat), Number(pt.lng)]).addTo(partnerLayer)
            .bindPopup('<strong>' + escHtml(pt.name) + '</strong>');
        }
      });
    }

    // Checklist
    const cl = data.checklist || {};
    const items = Array.isArray(cl.items) ? cl.items : [];
    const doneCount = items.filter(function (it) { return !!it.completed; }).length;
    if (els.checklistProgress) els.checklistProgress.textContent = doneCount + '/' + items.length;
    if (els.rideChecklist) {
      if (items.length === 0) {
        els.rideChecklist.textContent = 'No checklist items.';
      } else {
        els.rideChecklist.innerHTML = items.map(function (it) {
          return '<label class="d-flex align-items-center gap-2 py-1">'
            + '<input type="checkbox" class="form-check-input ride-checklist-cb" data-item-key="' + escHtml(it.key || it.item_key) + '"' + (it.completed ? ' checked' : '') + '>'
            + '<span>' + escHtml(it.label || it.title || it.key) + '</span>'
            + '</label>';
        }).join('');
      }
    }
  }

  function pollRideData() {
    if (typeof missionId === 'undefined' || !missionId) return;
    fetch('api-ride-data.php?mission_id=' + encodeURIComponent(missionId), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.ok) {
          renderData(data);
        } else {
          setConnectionState(false, (data && data.error) ? data.error : 'Unavailable');
        }
      })
      .catch(function () {
        setConnectionState(false, 'Offline');
      });
  }

  // ── GPS Ping & Status Actions ─────────────────────────────────────────────
  function sendPing(lat, lng, extra) {
    return postForm('api-ride-ping.php', Object.assign({
      mission_id: missionId,
      shift_id: typeof shiftId !== 'undefined' ? shiftId : 0,
      lat: lat,
      lng: lng,
    }, extra || {})).then(function (res) {
      if (res && res.ok) {
        if (els.lastPingText) els.lastPingText.textContent = 'Ping @ ' + new Date().toLocaleTimeString();
        pollRideData();
      } else if (res && res.error && els.gpsError) {
        els.gpsError.textContent = res.error;
        els.gpsError.classList.remove('d-none');
      }
      return res;
    });
  }

  function startGpsTracking() {
    if (!navigator.geolocation) {
      if (els.gpsError) {
        els.gpsError.textContent = 'Geolocation is not supported by this browser.';
        els.gpsError.classList.remove('d-none');
      }
      return;
    }
    if (els.gpsError) els.gpsError.classList.add('d-none');
    if (els.startBtn) els.startBtn.disabled = true;
    if (els.stopBtn) els.stopBtn.disabled = false;

    watchId = navigator.geolocation.watchPosition(
      function (pos) {
        lastGeo = {
          lat: pos.coords.latitude,
          lng: pos.coords.longitude,
          accuracy: pos.coords.accuracy,
          speed: pos.coords.speed,
          heading: pos.coords.heading,
        };
        sendPing(lastGeo.lat, lastGeo.lng, {
          accuracy: lastGeo.accuracy,
          speed: lastGeo.speed,
          heading: lastGeo.heading,
        });
      },
      function (err) {
        if (els.gpsError) {
          els.gpsError.textContent = err.message || 'GPS signal error.';
          els.gpsError.classList.remove('d-none');
        }
      },
      { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 }
    );
  }

  function stopGpsTracking() {
    if (watchId !== null && navigator.geolocation) {
      navigator.geolocation.clearWatch(watchId);
      watchId = null;
    }
    if (els.startBtn) els.startBtn.disabled = false;
    if (els.stopBtn) els.stopBtn.disabled = true;
  }

  function getCoordsForStatus(cb) {
    if (lastGeo) {
      cb(lastGeo.lat, lastGeo.lng);
      return;
    }
    if (navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        function (pos) {
          lastGeo = { lat: pos.coords.latitude, lng: pos.coords.longitude };
          cb(lastGeo.lat, lastGeo.lng);
        },
        function () {
          const pts = typeof routePoints !== 'undefined' && Array.isArray(routePoints) ? routePoints : [];
          if (pts.length > 0 && pts[0].lat && pts[0].lng) {
            cb(Number(pts[0].lat), Number(pts[0].lng));
          } else {
            cb(37.9838, 23.7275);
          }
        },
        { timeout: 5000 }
      );
    } else {
      cb(37.9838, 23.7275);
    }
  }

  // ── UI Event Bindings ─────────────────────────────────────────────────────
  function bindEvents() {
    if (els.startBtn) els.startBtn.addEventListener('click', startGpsTracking);
    if (els.stopBtn) els.stopBtn.addEventListener('click', stopGpsTracking);

    // Status & SOS buttons
    document.querySelectorAll('.ride-status-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const status = btn.getAttribute('data-status') || '';
        if (!status) return;
        getCoordsForStatus(function (lat, lng) {
          sendPing(lat, lng, { status: status }).then(function () {
            showToast('Status updated: ' + status);
          });
        });
      });
    });

    // Mobile tab bar
    document.querySelectorAll('#rideTabBar .ride-tab-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const target = btn.getAttribute('data-ride-tab-target');
        if (target && els.shell) {
          els.shell.setAttribute('data-active-tab', target);
          document.querySelectorAll('#rideTabBar .ride-tab-btn').forEach(function (b) {
            b.classList.toggle('active', b === btn);
          });
          if (target === 'map' && map) {
            setTimeout(function () { map.invalidateSize(); }, 100);
          }
        }
      });
    });

    // Collapsible cards
    document.querySelectorAll('.ride-card-toggle').forEach(function (hdr) {
      hdr.addEventListener('click', function () {
        const card = hdr.closest('.ride-card');
        if (card) card.classList.toggle('ride-card-collapsed');
      });
    });

    // Card visibility dropdown & toggles
    const cardVisBtn = document.getElementById('cardVisibilityToggle');
    const cardVisMenu = document.getElementById('cardVisibilityMenu');
    if (cardVisBtn && cardVisMenu) {
      cardVisBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        cardVisMenu.classList.toggle('show');
      });
      document.addEventListener('click', function () { cardVisMenu.classList.remove('show'); });
    }
    document.querySelectorAll('[data-card-toggle]').forEach(function (cb) {
      cb.addEventListener('change', function () {
        const target = document.getElementById(cb.getAttribute('data-card-toggle'));
        if (target) target.classList.toggle('d-none', !cb.checked);
      });
    });

    // Route visibility & Fullscreen map
    const routeVisBtn = document.getElementById('routeVisibilityToggle');
    if (routeVisBtn) {
      routeVisBtn.addEventListener('click', function () {
        routeVisible = !routeVisible;
        routeVisBtn.classList.toggle('active', routeVisible);
        if (map && routeLayer) {
          if (routeVisible) map.addLayer(routeLayer);
          else map.removeLayer(routeLayer);
        }
      });
    }

    const fsToggle = document.getElementById('rideMapFullscreenToggle');
    const fsExit = document.getElementById('rideMapFullscreenExit');
    if (fsToggle && els.shell) {
      fsToggle.addEventListener('click', function () {
        els.shell.classList.toggle('map-fullscreen');
        if (map) setTimeout(function () { map.invalidateSize(); }, 120);
      });
    }
    if (fsExit && els.shell) {
      fsExit.addEventListener('click', function () {
        els.shell.classList.remove('map-fullscreen');
        if (map) setTimeout(function () { map.invalidateSize(); }, 120);
      });
    }

    // Wake Lock toggle
    const wakeBtn = document.getElementById('wakeLockToggle');
    if (wakeBtn) {
      wakeBtn.addEventListener('click', function () {
        if (!('wakeLock' in navigator)) {
          showToast('Screen Wake Lock not supported in this browser.');
          return;
        }
        if (wakeLock) {
          wakeLock.release().then(function () {
            wakeLock = null;
            wakeBtn.classList.remove('active');
          });
        } else {
          navigator.wakeLock.request('screen').then(function (wl) {
            wakeLock = wl;
            wakeBtn.classList.add('active');
          }).catch(function () {
            showToast('Could not activate Wake Lock.');
          });
        }
      });
    }

    // Side Panels (Chat, Commands, Assistant, Activity, Safety)
    function wirePanel(toggleId, panelId, closeId, onOpen) {
      const t = document.getElementById(toggleId);
      const p = document.getElementById(panelId);
      const c = document.getElementById(closeId);
      if (t && p) {
        t.addEventListener('click', function () {
          const open = p.classList.toggle('d-none') === false;
          if (open && typeof onOpen === 'function') onOpen();
        });
      }
      if (c && p) {
        c.addEventListener('click', function () { p.classList.add('d-none'); });
      }
    }

    function loadChat() {
      const box = document.getElementById('chatMessages');
      if (!box) return;
      fetch('api-ride-chat.php?mission_id=' + encodeURIComponent(missionId), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          const msgs = (res && res.messages) ? res.messages : [];
          box.innerHTML = msgs.length
            ? msgs.map(function (m) { return '<div class="mb-2"><strong>' + escHtml(m.user_name || m.name) + ':</strong> ' + escHtml(m.message) + '</div>'; }).join('')
            : '<div class="ride-meta p-2">No messages yet.</div>';
        }).catch(function () {});
    }

    function loadCommands() {
      const box = document.getElementById('commandsList');
      if (!box) return;
      fetch('api-ride-commands.php?mission_id=' + encodeURIComponent(missionId), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          const cmds = (res && res.commands) ? res.commands : [];
          box.innerHTML = cmds.length
            ? cmds.map(function (c) { return '<div class="p-2 border-bottom"><strong>' + escHtml(c.command_type) + '</strong>: ' + escHtml(c.instruction || '') + '</div>'; }).join('')
            : '<div class="ride-meta p-2">No commands yet.</div>';
        }).catch(function () {});
    }

    function loadActivity() {
      const box = document.getElementById('activityList');
      if (!box) return;
      fetch('api-ride-activity-log.php?mission_id=' + encodeURIComponent(missionId), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          const rows = (res && (res.items || res.activities || res.logs)) ? (res.items || res.activities || res.logs) : [];
          box.innerHTML = rows.length
            ? rows.map(function (a) { return '<div class="p-2 border-bottom small">' + escHtml(a.created_at || '') + ' — ' + escHtml(a.message || a.title || '') + '</div>'; }).join('')
            : '<div class="ride-meta p-2">No activity logged yet.</div>';
        }).catch(function () {});
    }

    wirePanel('chatToggleBtn', 'chatPanel', 'chatCloseBtn', loadChat);
    wirePanel('chatTabBtn', 'chatPanel', 'chatCloseBtn', loadChat);
    wirePanel('commandsToggleBtn', 'commandsPanel', 'commandsCloseBtn', loadCommands);
    wirePanel('assistantToggleBtn', 'assistantPanel', 'assistantCloseBtn');
    wirePanel('activityToggleBtn', 'activityPanel', 'activityCloseBtn', loadActivity);
    wirePanel('safetyToggleBtn', 'safetyPanel', 'safetyCloseBtn');

    const chatForm = document.getElementById('chatForm');
    if (chatForm) {
      chatForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const inp = document.getElementById('chatInput');
        const msg = inp ? inp.value.trim() : '';
        if (!msg) return;
        postForm('api-ride-chat.php', { mission_id: missionId, message: msg }).then(function (res) {
          if (res && res.ok && inp) {
            inp.value = '';
            loadChat();
          }
        });
      });
    }

    const cmdForm = document.getElementById('commandCreateForm');
    if (cmdForm) {
      cmdForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const typeEl = document.getElementById('commandTypeSelect');
        const targetEl = document.getElementById('commandTargetSelect');
        const instEl = document.getElementById('commandInstructionInput');
        postForm('api-ride-commands.php', {
          mission_id: missionId,
          action: 'create',
          command_type: typeEl ? typeEl.value : 'free',
          target_user_id: targetEl ? targetEl.value : '0',
          instruction: instEl ? instEl.value.trim() : '',
        }).then(function (res) {
          if (res && res.ok && instEl) {
            instEl.value = '';
            loadCommands();
          }
        });
      });
    }

    // Controller Halt & RTB
    const haltBtn = document.getElementById('haltTriggerBtn');
    if (haltBtn) {
      haltBtn.addEventListener('click', function () {
        if (!window.confirm('Send Convoy HALT alert to all riders?')) return;
        postForm('api-ride-halt.php', { mission_id: missionId }).then(function (res) {
          showToast(res && res.ok ? 'Convoy HALT sent.' : (res.error || 'HALT failed.'));
        });
      });
    }
    const rtbBtn = document.getElementById('rtbTriggerBtn');
    if (rtbBtn) {
      rtbBtn.addEventListener('click', function () {
        if (!window.confirm('Send Return-to-Base recall notice?')) return;
        postForm('api-ride-recall.php', { mission_id: missionId }).then(function (res) {
          showToast(res && res.ok ? 'Recall notice sent.' : (res.error || 'Recall failed.'));
        });
      });
    }

    // Delegated clicks (resolve events, focus rider, checklist toggle)
    document.addEventListener('click', function (e) {
      const resBtn = e.target.closest('.resolve-event-btn');
      if (resBtn) {
        postForm('api-ride-event-resolve.php', { event_id: resBtn.getAttribute('data-event-id') }).then(pollRideData);
        return;
      }
      const focusBtn = e.target.closest('.focus-rider-btn');
      if (focusBtn && map) {
        map.setView([Number(focusBtn.getAttribute('data-lat')), Number(focusBtn.getAttribute('data-lng'))], 15);
      }
    });

    document.addEventListener('change', function (e) {
      if (e.target && e.target.classList.contains('ride-checklist-cb')) {
        postForm('api-ride-checklist.php', {
          mission_id: missionId,
          item_key: e.target.getAttribute('data-item-key'),
          completed: e.target.checked ? '1' : '0',
        }).then(pollRideData);
      }
    });
  }

  // ── Boot ──────────────────────────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', function () {
    initMap();
    bindEvents();
    updateClock();
    setInterval(updateClock, 1000);
    pollRideData();
    const pollMs = (typeof pingIntervalMs === 'number' && pingIntervalMs >= 4000) ? pingIntervalMs : 10000;
    setInterval(pollRideData, pollMs);
  });
})();
