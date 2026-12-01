# VolunteerOps "Action Room" — Research Notes for Ride Control

**Purpose of this document:** a reference for porting relevant pieces of VolunteerOps'
"Action Room" (Αίθουσα Επιχειρήσεων) into EasyRide's own live-ops screen ("Ride
Control" / `ops-dashboard.php`). This is research only — nothing described here
has been built in EasyRide yet. Use it as the starting point for later
brainstorm → spec → plan conversations, one feature at a time.

**Source:** [`TheoSfak/volunteer-ops`](https://github.com/TheoSfak/volunteer-ops)
(public, AGPL-3.0), cloned locally to `C:\Users\user\Desktop\volunteer-ops` for
this research. At time of writing: v3.188, ~106,000 lines of PHP across 690+
files. VolunteerOps is EasyRide's own ancestor codebase — before the
motorcycle-club rebrand, this project served volunteer search-and-rescue (SAR)
and civil-protection teams (built for **Επίδρασις**, a real Greek humanitarian/SAR
organisation). EasyRide forked away from it early; VolunteerOps kept evolving
independently and now carries substantially more tactical sophistication in
this one area than EasyRide's `ops-dashboard.php` does today.

Key files studied (all paths relative to the `volunteer-ops` clone):
- `war-room.php` (12,932 lines) — the entire Action Room page: map, all cards, all client JS
- `includes/functions-warroom.php` (5,017 lines, 83 functions) — every backend behaviour
- `includes/war-room-layout.php` — the 38-card registry + drag/drop layout persistence
- `includes/lpb-rings.php` — statistical search-ring distance table + caveats
- `includes/wildfire.php`, `api-fire-location.php` — NASA FIRMS integration
- `mission-sector.php`, `mission-sector-coverage.php` — search-sector drawing & coverage math
- `mission-dispatch.php`, `mission-route.php` — dispatch points & route orders
- `volunteer-teams.php`, `missing-person-guide.php` — team admin, bilingual LPB explainer page
- `sql/schema.sql` — full data model (40+ tables backing this one feature)
- `docs/manual-admin.html` §18 — the clearest single write-up of the feature, in
  the developer's own words (quoted extensively below); however this manual is
  stamped v3.136 vs the repo's current v3.188, so it **predates** several newer
  sub-features (LPB rings, restricted-area breach detection, NASA FIRMS,
  visitor tags, K9 handlers, mission scoring/narrative analytics) — those are
  documented here from code/schema instead.

---

## 1. What it is (in VolunteerOps' own words)

> The Action Room is the live tactical picture for an open mission. It is what
> separates VolunteerOps from every roster-and-shifts tool.

> Most volunteer management tools stop at rosters and shifts. Most tactical
> mapping tools ignore the roster entirely. VolunteerOps is both, in one
> system, because the people who built it run missions with it.

One page, per mission, that a command staff member opens the moment a mission
goes live and leaves open — on a shared screen, a laptop, or their phone — for
the mission's entire duration. It auto-refreshes every 5 seconds. Every
approved participant gets a simpler mobile view of the same page ("Field
Mode"). The account viewing it **never auto-logs-out from inactivity** while
this page is open — deliberately, since the whole point is silent, unattended
monitoring for hours.

---

## 2. Feature inventory

Grouped by function, not by the manual's numbering (which mixes stable and
newer features). Each item names its EasyRide-relevance at the end — 🟢 direct
fit, 🟡 plausible/lower-priority, 🔴 SAR-specific, unlikely to port.

### 2.1 Live map & GPS 🟢
- Every approved participant sends their GPS ping manually (button) or
  automatically every few minutes while the page is open on their phone.
- Colour-coded pins by team; a ping **never disappears** — it fades and shows
  "stale ping" instead, rather than vanishing (avoids the false impression a
  volunteer went offline).
- Movement detection (small running icon + direction arrow) distinguishes real
  movement from GPS jitter — same problem EasyRide already solved for Ride Mode
  jitter-filtering (`rideFilterJitterPoints()`), worth comparing approaches.
- Click a pin → popup with name/team/time + a "🧭 Navigate" button that opens
  Google Maps with a route to that point.
- **Team Routes / history playback**: toggles the map from live pins to each
  volunteer's full track as a coloured line, filterable by team, with a
  play/scrub timeline bar — "how did this team's position evolve" instead of
  only the current snapshot. EasyRide already has an equivalent for missions
  (Ride Replay) — this is the same idea applied live, mid-mission, not just
  post-mission.
- Fullscreen map toggle for a shared ops-room screen.

### 2.2 Teams 🟢
- Command staff create/disband teams mid-mission from approved participants.
- Auto-suggested NATO-phonetic codenames (Alpha, Bravo, Charlie, ... Zulu) with
  a random number, or a custom name — each team gets an automatic colour used
  consistently across pins, badges, and route lines. A member belongs to
  exactly one team at a time.
- Assigning a team notifies every member individually, naming their teammates
  and who the leader is.
- Table: `mission_teams` (codename, team_number, color, **briefing_token** —
  see §2.11), `mission_team_members`.

### 2.3 Commands / requests 🟢
Four request types, each nameable to specific people or "everyone active":
- **Location** — ask for an immediate position update
- **Photo** / **Video** — ask for field media
- **Free command** — any written instruction; the recipient must acknowledge
  it themselves (Received → Completed) from their own "My Commands" card
- Every request arrives as a loud notification (banner + alarm sound) to its
  recipients, and quietly to everyone else for situational awareness
- A "Response Times" view shows how fast each team answered each request

### 2.4 Dispatch (point/area) 🟢
- Click-to-place a point, or click-sequence to draw an area (auto-closes near
  the first point) — with address search to jump the map first.
- Sent to one team or "all" — stays permanently visible to the right
  recipients with a colour-coded label until deleted.
- Shows a live **ETA** for the target team, computed from their most recent
  ping (`computeDispatchEta()` — tries an OSRM routing call first,
  `fetchOsrmEtaMinutes()`, falls back to `straightLineEtaMinutes()` if that
  fails — exactly the routing-with-fallback pattern EasyRide already uses for
  ride distance estimates).
- `ring_index` column: a dispatch point can be auto-generated directly from an
  LPB search ring (see §2.6) instead of hand-drawn.

### 2.5 Route Orders 🟡 (high value, but the single most complex piece)
The most sophisticated command tool: an ordered, numbered sequence of GPS
waypoints a team (or a hand-picked subset of people, even across multiple
teams) must visit in order.
- Draw on a fullscreen map, drag to reorder, arrows for fine reordering.
- Per-waypoint optional: label, instructions, expected dwell time, and
  require-photo / require-video / require-note flags.
- **Not always a whole team**: can target a subset of one team ("only 2 of the
  4 members, the rest aren't notified and can't act on it") or a hand-picked
  mixed group from several teams at once ("one person borrowed from each
  team") — `mission_route_members` is the actual authorization boundary, kept
  independent of `mission_teams.team_id`, which is only the nominal
  badge/history label.
- Team side: "My Route" card, step by step (Departed → Arrived → Completed),
  each step with its own navigate button, even for future not-yet-reached
  points. Arrival is **GPS-verified** — `arrived_lat/lng/accuracy_m/distance_m`
  are recorded, not just self-declared.
- Admin side: live per-waypoint progress, can edit points, skip one, or cancel
  the whole route.
- **Offline-safe**: if a volunteer loses signal mid-report (or mid-SOS), the
  action queues on-device and syncs once connectivity returns, timestamped
  for when it actually happened in the field, not when the network came back.
- For a club, this maps naturally onto **planned multi-stop group rides** — "ride
  to point A, regroup, then point B" — with the same per-stop
  photo/note-required and progress-tracking mechanics. Lower priority than
  §2.1–2.4 since it's the biggest single build.

### 2.6 Search planning — sectors, buildings, LPB rings 🔴
SAR-specific, unlikely to have a club use case, but documented for completeness:
- **Search sectors**: hand-drawn polygons assigned to a team, with a full
  status lifecycle (`not_started → assigned → en_route → in_progress →
  completed → needs_recheck`) and an append-only status-change log
  (`mission_sector_status_log`).
- **Urban sub-mode**: a sector can contain individual **buildings** (pinned
  points) each with a **floor count**, and each floor tracked
  checked/unchecked independently (`mission_sector_buildings` +
  `mission_sector_building_floors`) — floor 0 (ground) is always mandatory.
- **Coverage math**: `computeMissionSectorCoverage()` / `computeMissionRing
Coverage()` compute what % of a sector/ring has actually been covered, from
  volunteers' recorded GPS tracks — bounded by a hard safety-valve constant
  (`RING_COVERAGE_MAX_RADIUS_METERS = 5000`) specifically to avoid an
  unbounded synchronous-PHP-timeout on a big ring on a long mission.
- **LPB statistical search rings**: concentric probability-radius rings
  (25th/50th/75th/95th percentile "where similar past cases were found")
  around a missing person's last-seen point, keyed by subject category (child,
  dementia, hiker, despondent, hunter, climber/biker...). The distance table
  (`includes/lpb-rings.php`) is explicitly **hand-compiled, illustrative,
  not a reproduction of any proprietary SAR dataset, and not reviewed by
  anyone with formal search-planning training** — gated off by default
  (`search_rings_enabled` setting) with visible on/off status and a caveat box
  everywhere it's shown, and there's a whole bilingual explainer page
  (`missing-person-guide.php`) walking through what the rings mean and don't
  mean. This caution is worth copying as a *pattern* even where the specific
  feature doesn't apply — same posture as `includes/weather.php`'s
  `computeExposureUrgency()` already in that codebase.

### 2.7 SOS & emergency alerts 🟢
- SOS button → records GPS, triggers a loud alarm **for command staff only**:
  pulsing red screen corners, looping siren, scrolling banner over the map.
  Ack → Resolved lifecycle (`mission_sos_alerts`).
- 5-minute mute (cannot be extended, and a *new* SOS always sounds regardless
  of an existing mute) — deliberately can't be silenced indefinitely.
- **"End Mission / RTB" (return to base)**: a big button that recalls the
  entire mission with its own loud alarm — full-screen dark green (not red,
  deliberately distinct from SOS: a recall, not an emergency) with scrolling
  text + siren.
- **Restricted-area breach detection** (🟡 — the mechanism is generic,
  useful; the "restricted area" concept itself would need reframing for a
  club, e.g. an out-of-bounds/off-route alert instead of a hazard zone):
  every incoming GPS ping is checked against drawn polygons
  (`checkRestrictedAreaBreach()`) — entering one auto-logs a breach and alerts
  command staff (`mission_restricted_areas` + `_breaches`, tracking
  entry/exit/ack/resolve). This is real-time geofencing, not just a drawn
  overlay.

### 2.8 Communication 🟢
- **Chat**: one mission-wide room + one private room per team (staff ↔ that
  team's members). A message in a team's private room notifies its members
  loudly. Both kinds export to CSV.
- **Global broadcast**: one-way announcement to every active field volunteer.
- Photos/videos (requested or spontaneous) land in a compact panel next to
  the map; every submission notifies loudly.

### 2.9 Field reporting 🔴 (SAR/medical-specific, but the *shape* is reusable)
- **Shortage reports** (🟡): personnel/equipment/medical/vehicle/other with a
  severity level; high/critical gets SOS-grade alerting. Seen/Resolved/
  Unresolved workflow with a note that stays visible in the activity log
  forever. The general "report a problem in the field, admin acks/resolves
  with a note" shape could map onto e.g. a mechanical breakdown / need-fuel
  report on a group ride.
- **Incident reports** (🔴, medical-specific): trauma/cardiac/respiratory/
  burn/allergic/etc, severity, unknown-patient handling, outcome tracking
  (stayed on site / transported — with destination / declined / deceased).
  Patient name and phone are **masked** (`maskPatientName()`/
  `maskPatientPhone()`) in less-privileged views — worth noting the *pattern*
  (PII masking by role) even though the feature itself doesn't apply to
  EasyRide.
- **Points of interest**: a physical clue photographed while searching,
  auto-GPS-tagged; multiple nearby photos from different people
  automatically group into one pin instead of one-per-photographer
  (`mission_photos.poi_id`).

### 2.10 Situational-awareness overlays 🔴
- **NASA FIRMS wildfire hotspots**: near-real-time VIIRS satellite fire
  detections overlaid on the map, with confidence/brightness/fire-radiative-
  power, cached per-mission (`fire_hotspot_cache`) to respect the API's
  fair-use limits, plus an on-demand reverse-geocode of a hotspot's location
  (`api-fire-location.php`, Nominatim, only on popup-open — never precomputed
  for every hotspot). Not relevant to a motorcycle club.
- **Weather + "exposure urgency"** and a **map compass** overlay — feature-
  flagged (`exposure_urgency_enabled`, `weather_map_compass_enabled`), same
  caveat-everywhere posture as the LPB rings.

### 2.11 External participants 🟡
- **External guests**: `getExternalGuestMissionIds()` — non-member people
  (other agencies, mutual-aid volunteers) can get scoped access to one
  mission's Action Room without being full org members.
- **Visitor tags**: a simple tagging system for *who else is on scene* —
  seeded with Citizen / Police / Fire Department / ΕΜΑΚ (Greek special rescue
  unit) / Civil Protection, each with its own colour+icon
  (`mission_visitor_tags`). For a club this could become "who's riding with us
  today that isn't a member" (guest riders, a partner club).
- **Country flags** (`flagHtml()`) for international volunteers/teams —
  relevant if a club ever hosts joint rides with a foreign chapter.
- **K9 handlers** (`k9Handlers()`, `k9BadgeHtml()`) — 🔴 SAR-dog-specific,
  not relevant.
- **Team briefing link** (`mission_teams.briefing_token`): each team gets its
  own shareable, presumably no-login briefing view — same *pattern* as
  EasyRide's own `replay_share_token` on missions (Ride Replay public link).
  Worth reusing that exact mechanism for a "team/group briefing" link if this
  gets built.

### 2.12 Activity log, reports, exports 🟢
- One unified chronological feed of everything: dispatches, commands, field
  status changes (SOS included), GPS pings, shortage reports.
- CSV export of the whole feed.
- **PDF report**: printable archival report (activity + response times +
  photos), accessible even after the mission closes.
- A parallel **staff-only hand-typed note** channel
  (`mission_activity_notes`, `staff_only` flag) — the only entries in that
  feed a human writes directly; everything else is system-generated. Kept
  separate from the volunteer-visible copy of the same feed.

### 2.13 Mission scoring & narrative analytics 🟡 (bigger, later-phase idea)
A whole layer on top of the Action Room that VolunteerOps' admin manual
doesn't document at all (added after the manual was last regenerated):
- `computeMissionScore()` — a tiered, multi-pillar quantitative score for how
  a mission was run (response speed, coverage, forgotten-ping penalties...).
- `generateMissionObserverNarrative()`, `generateCommandNarrative()`,
  `generateTeamComparisonNarrative()` — **template-based natural-language
  report generation**: turns the computed metrics into readable prose
  (no LLM call — deterministic phrase-selection based on score/tier), for
  after-action review without a human having to write it up.
- `computeWarRoomTypeAggregates()` + `generateWarRoomComparisonNarrative()` —
  org-wide trend analytics comparing mission types across date ranges (e.g.
  this quarter vs last).
- For EasyRide this could eventually become "how did this ride/rally go"
  and/or club-wide participation-trend reporting — genuinely interesting, but
  a substantial standalone feature in its own right. Worth a dedicated
  brainstorm later, not bundled into an initial Ride Control pass.

### 2.14 Field Mode & Fullscreen 🟢
- Volunteers get a simplified mobile view ("Field Mode"): ping/status/SOS,
  their own commands, shortage reporting, chat — no command map. Auto-enabled
  on mobile, toggleable by the volunteer.
- Fullscreen mode hides the app's sidebar and expands the Action Room to full
  width — for a shared ops-room display.

### 2.15 Map annotation 🟢
- Freehand pencil tool directly on the shared map: lines, arrows, text labels
  — visible to every approved participant until erased. Simple, cheap,
  surprisingly useful for "circle this area" style live communication.

### 2.16 Customisable card layout 🟡
- The whole page is composed of **38 named cards** (`includes/war-room-
  layout.php`'s `warRoomDefaultLayout()`), each admin can drag/reorder across
  two zones (main/sidebar), show/hide individually, and set some to half-width
  — persisted per-user (`war_room_layouts` table) and reconciled against
  what actually renders this request (a card hidden last time a required
  precondition didn't hold yet — e.g. no teams — reappears once it does,
  without clobbering the rest of the saved layout). A nice UX pattern if
  Ride Control ever grows enough cards to need it; overkill for a first pass.

---

## 3. Full data model reference

Every table found backing this feature (see `sql/schema.sql` in the clone for
exact columns/types):

| Table | Purpose |
|---|---|
| `mission_teams`, `mission_team_members` | Teams and membership |
| `mission_presence` | Live "who has this mission's Action Room open right now" |
| `mission_dispatch_points`, `dispatch_eta_cache`, `mission_dispatch_acks`, `mission_dispatch_receipts` | Dispatch points/areas + live ETA + ack tracking |
| `mission_routes`, `mission_route_waypoints`, `mission_route_progress`, `mission_route_members` | Route Orders (see §2.5) |
| `mission_search_sectors`, `mission_sector_status_log`, `mission_sector_buildings`, `mission_sector_building_floors` | Search sectors + urban building/floor sub-tracking |
| `mission_missing_persons` | One profile per mission — name, description, last-seen point/time, subject_category (LPB) |
| `mission_sos_alerts` | SOS lifecycle |
| `mission_restricted_areas`, `mission_restricted_area_breaches` | Hazard polygons + geofence breach log |
| `mission_shortage_reports` | Resource shortage tickets |
| `mission_incidents` | Field medical incidents (masked PII) |
| `mission_points_of_interest` (+ `mission_photos.poi_id`) | Evidence photo pins, grouped |
| `mission_chat_messages` | Mission-wide + per-team chat |
| `mission_activity_notes` | Staff-only hand-typed log entries |
| `mission_visitor_tags` | On-scene external-agency tagging |
| `fire_hotspot_cache` | Cached NASA FIRMS results per mission |
| `war_room_layouts` | Per-admin card layout customisation |
| `volunteer_teams` | *(older/base concept — check if distinct from `mission_teams` before reusing; likely legacy)* |
| `tasks`, `subtasks`, `task_assignments`, `task_comments` | **General** org task manager — not Action-Room-specific, EasyRide already has an equivalent (`tasks.php`) |

---

## 4. Engineering patterns worth carrying over regardless of feature scope

These showed up repeatedly and are good practice independent of which
specific feature gets built:

1. **Feature-flag every uncertain/unvalidated feature, with a visible
   on/off badge and an explicit caveat in the UI.** LPB rings, exposure
   urgency, and the weather compass are all off by default and clearly
   marked as planning aids, not authorities, everywhere they appear.
2. **Offline-safe action queuing**: field actions (route progress, SOS)
   queue on-device and sync with their *real* field timestamp once
   connectivity returns, rather than silently failing or timestamping at
   sync-time.
3. **GPS-verified completion, not just self-declared**: route waypoint
   arrival stores accuracy and distance-from-target alongside the
   timestamp.
4. **Bounded computation with a named safety-valve constant**
   (`RING_COVERAGE_MAX_RADIUS_METERS`) rather than an unbounded loop that
   *could* time out on a big/busy mission — cheap insurance, easy to retune.
5. **Routing-with-fallback** for ETAs (OSRM → straight-line) — EasyRide
   already does exactly this for ride distances; worth reusing the same
   fallback function if dispatch/route ETAs get built.
6. **Staff-only vs. shared views of the same feed**, via a boolean flag on
   the row (`staff_only` on activity notes) rather than a separate table —
   keeps one source of truth, filtered per viewer.
7. **A public/no-login share token per sub-object** (team briefing link) —
   same mechanism as EasyRide's own `replay_share_token`; reuse the pattern
   rather than reinventing it.
8. **A server-side card whitelist that both the read path and the write
   path (`api-war-room-layout.php`) check against** — the persistence layer
   never trusts client-submitted card ids blindly.

---

## 5. Suggested rough phasing (not a plan — just a starting point to discuss)

Roughly in order of "value per unit of build effort," based on 🟢/🟡/🔴 above:

1. **Live map + GPS pings + fading-not-vanishing pins + fullscreen** — the
   foundational piece; `ops-dashboard.php` may already have a version of
   this worth comparing against rather than starting from zero.
2. **Teams** (codenames, colours, single-membership, assignment
   notifications).
3. **SOS + mute + End-Mission/RTB recall**, reusing EasyRide's existing SOS
   plumbing if `ops-dashboard.php` already has one.
4. **Chat** (mission-wide + per-team) and **broadcast**.
5. **Dispatch points** with ETA (reusing the OSRM-with-fallback pattern).
6. **Activity log + CSV/PDF export.**
7. **Map annotation tool** (cheap, high perceived value).
8. **Route Orders** — biggest single build; do this once the above feels
   solid, and once there's a real "multi-stop planned ride" use case to
   design it against rather than building it speculatively.
9. Everything in 🔴 (search sectors, LPB rings, FIRMS, K9, masked medical
   incidents) — skip; SAR-specific, no club use case.
10. Mission scoring/narrative analytics (§2.13) — interesting, but treat as
    its own future feature request, not part of an initial Ride Control pass.

**How to use this next:** when picking one of the above to actually build,
come back to this document's matching §2.x section for the exact
table/function names in the VolunteerOps clone, then run a normal
brainstorm → design spec → implementation plan pass scoped to EasyRide's own
schema and rebrand vocabulary (mission → δράση, volunteer → member, shift →
Κύκλος Συμμετοχών, team → probably "ομάδα βόλτας" or similar — pick a name
the same way the Κύκλος Συμμετοχών rename was chosen, don't just transliterate).
