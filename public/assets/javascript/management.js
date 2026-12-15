"use strict";
const studentFields = JSON.parse(document.body.dataset.studentFields);
const collections = {
  seats: ["seat_code", "area", "seat_type", "facilities", "status"],
  floors: ["name", "floor_number", "status"],
  areas: ["name", "floor", "description", "status"],
  elements: ["label", "kind", "floor", "position_x", "position_y"],
  accounts: ["first_name", "role", "status"],
  announcements: ["title", "content", "published_at", "status"],
  audit: ["actor", "action", "entity_type", "entity_id", "reason", "created_at"],
  sessions: [
    "student",
    "seat_code",
    "check_in_at",
    "expected_end_at",
    "verification_status",
    "extension_requested",
    "status",
  ],
  reservations: ["student", "seat_code", "reserved_at", "expires_at", "status"],
  queue: ["student", "area", "seat_code", "joined_at", "expires_at", "status"],
  notifications: ["title", "message", "created_at", "status"],
};
const filters = {
  seats: ["active", "blocked", "archived"],
  floors: ["active", "archived"],
  areas: ["active", "archived"],
  accounts: ["active", "pending", "disabled", "archived"],
  sessions: ["active", "review", "completed", "terminated"],
  reservations: ["pending", "confirmed", "checked_in", "cancelled", "expired", "completed"],
  queue: ["waiting", "offered", "claimed", "left", "expired"],
  notifications: ["read", "unread"],
  announcements: ["published", "archived"],
};
const collectionLabels = { elements: "Landmarks", queue: "Waiting list", audit: "Audit trail" };
const fieldLabels = {
  first_name: "Name",
  last_name: "Last name",
  seat_code: "Seat",
  seat_type: "Seat type",
  check_in_at: "Checked in",
  expected_end_at: "Expected end",
  expires_at: "Expires",
  reserved_at: "Reserved",
  joined_at: "Joined",
  verification_status: "Verification",
  extension_requested: "Extension requested",
  created_at: "Date",
  published_at: "Published",
};
const recordLabel = (key) => collectionLabels[key] || pretty(key);
const columnLabel = (key) => fieldLabels[key] || pretty(key);
const singular = {
  seats: "seat",
  floors: "floor",
  areas: "area",
  elements: "landmark",
  accounts: "account",
  announcements: "announcement",
};
let listKey = "",
  listPage = 1,
  listRows = [],
  listGeneration = 0,
  noticeVersion = null;
function listConfig() {
  const status = $("#record-status").value;
  const [sort, direction] = $("#record-sort").value.split(":");
  return {
    collection: listKey,
    page: listPage,
    search: $("#record-search").value,
    status: status.startsWith("task:") ? "" : status,
    task: status.startsWith("task:") ? status.slice(5) : "",
    sort,
    direction,
  };
}
function pairList(list) {
  return list.map((a) => [a.id, a.name]);
}
function actions(row) {
  const id = row.id,
    actions = [],
    act = (name, key) => actions.push(button(name, key, "secondary small", id));
  if (
    singular[listKey] &&
    row.status !== "archived" &&
    !(listKey === "accounts" && Number(row.can_manage_library) === 1)
  ) {
    if (listKey !== "announcements") act("Edit", "edit-record");
    if (listKey === "accounts" && row.status === "active") act("Reset code", "issue-reset");
    if (listKey === "seats") {
      actions.push('<a class="secondary small" href="' + esc(url("api/qr", { id })) + '">QR label</a>');
      act("Rotate QR", "regenerate");
    }
    if (listKey !== "accounts") act("Archive", "archive");
  }
  if (listKey === "sessions" && ["active", "review"].includes(row.status)) {
    if (student) {
      act("Check out", "checkout");
      if (!+row.extension_requested) act("Request extension", "request-extension");
    } else {
      if (row.status === "active" && row.verification_status !== "verified") act("Verify", "verify");
      if (+row.extension_requested || row.status === "review") act("Extend", "extend");
      if (+row.extension_requested) act("Decline", "reject");
      act("End session", "end");
    }
  }
  if (listKey === "reservations" && ["pending", "confirmed"].includes(row.status)) act("Cancel", "cancel");
  if (listKey === "queue" && ["waiting", "offered"].includes(row.status)) act("Remove", "leave");
  if (listKey === "notifications" && row.status === "unread") act("Mark read", "read");
  return actions;
}
function formatCell(k, row) {
  const v = row[k];
  if (listKey === "accounts" && k === "first_name")
    return (
      '<span class="record-name">' +
      esc(row.first_name + " " + row.last_name) +
      '</span><span class="record-subtitle">' +
      esc(row.email) +
      "</span>"
    );
  if (k === "status" || k === "verification_status") return pill(v);
  if (k.endsWith("_at")) return esc(dateTime(v));
  if (k === "extension_requested") return +v ? "Yes" : "No";
  return esc(v ?? "—");
}
async function loadRows() {
  const generation = ++listGeneration;
  const collection = listKey;
  const data = await api("records", null, listConfig());
  if (generation !== listGeneration || collection !== listKey) return;
  listRows = data.rows;
  listPage = data.page;
  const cols = collections[listKey].filter((c) => !student || c !== "student");
  const head =
    cols.map((c) => '<th role="columnheader" scope="col">' + esc(columnLabel(c)) + "</th>").join("") +
    '<th role="columnheader" scope="col" class="record-action">Actions</th>';
  const body = $("#records-body");
  const criteria = listConfig();
  if (data.rows.length) {
    body.innerHTML =
      '<div class="table-wrap"><table class="record-table" role="table" aria-labelledby="list-title"><thead role="rowgroup"><tr role="row">' +
      head +
      '</tr></thead><tbody role="rowgroup">' +
      data.rows
        .map(
          (row) =>
            '<tr role="row">' +
            cols
              .map(
                (c, index) =>
                  '<td role="cell" class="' +
                  (index === 0 ? "record-main" : "") +
                  '" data-label="' +
                  esc(columnLabel(c)) +
                  '">' +
                  formatCell(c, row) +
                  "</td>",
              )
              .join("") +
            '<td class="record-action" role="cell">' +
            button(actions(row).length ? "Manage" : "Details", "detail", "secondary small", row.id, false) +
            "</td></tr>",
        )
        .join("") +
      "</tbody></table></div>";
  } else {
    const filtered = criteria.search || criteria.status || criteria.task;
    const help = {
      seats: "Add your first seat after creating a floor and an area.",
      floors: "Add a floor to start building your library layout.",
      areas: "Add an area to group seats on a floor.",
      elements: "Mark entrances, desks and other points on a floor.",
      notifications: "Updates about bookings and your account appear here.",
    };
    body.innerHTML =
      '<div class="record-empty"><strong>' +
      (filtered ? "No matching records" : "No " + recordLabel(listKey).toLowerCase() + " yet") +
      "</strong>" +
      (filtered ? "Change your search or filters." : help[listKey] || "") +
      "</div>";
  }
  const pager = $("#pagination");
  pager.hidden = data.total === 0;
  if (data.total) {
    const first = (data.page - 1) * data.size + 1;
    const last = Math.min(data.page * data.size, data.total);
    pager.innerHTML = "<span>" + first + "–" + last + " of " + data.total + "</span>";
    if (data.total > data.size) {
      pager.insertAdjacentHTML(
        "beforeend",
        '<div class="controls"><button class="secondary small" id="prev" ' +
          (data.page <= 1 ? "disabled" : "") +
          '>Previous</button><button class="secondary small" id="next" ' +
          (last >= data.total ? "disabled" : "") +
          ">Next</button></div>",
      );
      $("#prev").onclick = () => {
        listPage--;
        safeReload();
      };
      $("#next").onclick = () => {
        listPage++;
        safeReload();
      };
    }
  }
  writeState();
}
const safeReload = () => loadRows().catch((e) => message(e.message));
function recordShell() {
  return (
    '<section class="panel" aria-labelledby="list-title"><h2 id="list-title" class="sr-only"></h2>' +
    '<form id="record-filter" class="toolbar"><input type="search" id="record-search" aria-label="Search records" placeholder="Search records">' +
    '<select id="record-status" aria-label="Filter records"></select><select id="record-sort" aria-label="Sort records"></select>' +
    '<button class="secondary">Apply filters</button><div id="list-actions" class="controls"></div></form>' +
    '<div id="records-body" aria-live="polite"></div><div class="pager" id="pagination" hidden></div></section>'
  );
}
async function setCollection(key, initialFilter = "") {
  listKey = key;
  listPage = 1;
  listRows = [];
  $("#records-body").innerHTML = '<p class="empty">Loading records…</p>';
  $("#pagination").hidden = true;
  $("#list-title").textContent = recordLabel(key);
  $("#record-search").value = "";
  const status = $("#record-status");
  const tasks =
    key === "sessions" && !student
      ? [
          ["verification", "Awaiting verification"],
          ["extension", "Extension requested"],
          ["active", "Current sessions"],
        ]
      : key === "queue" && !student
        ? [["waiting", "Current waiting list"]]
        : [];
  status.hidden = !filters[key]?.length && !tasks.length;
  status.innerHTML =
    '<option value="">All statuses</option>' +
    (filters[key] || [])
      .map((k) => '<option value="' + esc(k) + '">' + esc(pretty(k)) + "</option>")
      .join("") +
    tasks.map(([value, label]) => '<option value="task:' + value + '">' + label + "</option>").join("");
  if (Array.from(status.options).some((option) => option.value === initialFilter))
    status.value = initialFilter;
  const nameField = {
    seats: "seat_code",
    floors: "name",
    areas: "name",
    elements: "label",
    accounts: "email",
    announcements: "title",
    audit: "action",
    sessions: "seat_code",
    reservations: "seat_code",
    queue: student ? "area" : "student",
    notifications: "title",
  }[key];
  const sortOptions = [
    ["id:desc", "Newest first"],
    ["id:asc", "Oldest first"],
    [nameField + ":asc", columnLabel(nameField) + " A–Z"],
    [nameField + ":desc", columnLabel(nameField) + " Z–A"],
  ];
  if (filters[key]?.length) sortOptions.push(["status:asc", "Status A–Z"], ["status:desc", "Status Z–A"]);
  $("#record-sort").innerHTML = sortOptions
    .map(([value, label]) => '<option value="' + value + '">' + esc(label) + "</option>")
    .join("");
  $("#list-actions").innerHTML = singular[key]
    ? button("Add " + singular[key], "add-record", "primary")
    : key === "notifications"
      ? button("Mark all read", "read-all", "secondary")
      : "";
  $("#list-actions").hidden = !$("#list-actions").firstElementChild;
  $("#record-filter").onsubmit = (e) => {
    e.preventDefault();
    listPage = 1;
    safeReload();
  };
  for (const b of $$("[data-collection]")) {
    const selected = b.dataset.collection === key;
    b.classList.toggle("active", selected);
    b.setAttribute("aria-pressed", String(selected));
  }
  writeState();
  await loadRows();
}
function collectionTabs(keys) {
  return (
    '<div class="tabs">' +
    keys
      .map(
        (k) =>
          '<button type="button" class="chip" data-collection="' + k + '">' + recordLabel(k) + "</button>",
      )
      .join("") +
    "</div>"
  );
}
function recordForm(row = {}) {
  const type = singular[listKey],
    existing = !!row.id;
  let fields = [],
    action = type === "landmark" ? "element" : type;
  const floors = pairList(model.layout.floors),
    areas = pairList(model.layout.areas);
  const pos = [
    ["position_x", "Horizontal position (%)", "number"],
    ["position_y", "Vertical position (%)", "number"],
  ];
  if (
    !existing &&
    ((["area", "landmark"].includes(type) && !floors.length) || (type === "seat" && !areas.length))
  ) {
    showDialog(
      "Add " + type,
      '<p class="muted">' +
        (type === "seat" ? "Add a floor and an area before adding a seat." : "Add a floor first.") +
        "</p>",
    );
    return;
  }
  if (type === "floor")
    fields = [
      ["name", "Floor name"],
      ["floor_number", "Floor number", "number"],
    ];
  if (type === "area")
    fields = [
      ["floor_id", "Floor", "select", floors],
      ["name", "Area name"],
      ["description", "Description", "text", null, true],
    ];
  if (type === "seat")
    fields = [
      ["area_id", "Library area", "select", areas],
      ["seat_code", "Unique seat number"],
      ["seat_type", "Seat type"],
      ["facilities", "Facilities", "text", null, true],
      ...pos,
      ["rotation", "Rotation (degrees)", "number"],
    ];
  if (type === "landmark")
    fields = [
      ["floor_id", "Floor", "select", floors],
      ["kind", "Landmark type", "select", ["entrance", "exit", "desk", "table", "label"]],
      ["label", "Label"],
      ...pos,
    ];
  if (type === "account")
    fields = [
      ...identityFields((row.role_id ?? 1) == 1, row),
      [
        "role_id",
        "Role",
        "select",
        [
          [1, "Student"],
          [2, "Librarian"],
        ],
      ],
      ["account_status", "Account status", "select", ["active", "pending", "disabled", "archived"]],
    ];
  if (type === "announcement") {
    action = "announce";
    fields = [
      ["title", "Title"],
      ["content", "Announcement", "textarea"],
    ];
  }
  if (existing || ["account", "announcement"].includes(type)) fields.push(reason);
  editForm(
    (existing ? "Edit " : "Add ") + type,
    action,
    fields,
    {
      position_x: 50,
      position_y: 50,
      rotation: 0,
      floor_number: 1,
      ...row,
      account_status: row.status || "active",
    },
    existing ? { id: row.id } : {},
  );
  if (type === "account") {
    const form = $("#edit-form");
    form.elements.role_id.addEventListener("change", () => {
      for (const name of ["student_id", "course", "year_level"]) {
        form.elements[name].required = form.elements.role_id.value === "1";
      }
    });
  }
}
function identityFields(isStudent = false, values = {}) {
  const choices = (name, prompt, allowed) => {
    const options = [["", prompt], ...allowed];
    const current = values[name];
    if (current && !allowed.includes(String(current))) {
      options.push([current, current + " (update required)"]);
    }
    return options;
  };
  return [
    ["first_name", "First name"],
    ["last_name", "Last name"],
    ["email", "Email address", "email"],
    [
      "student_id",
      "Student ID",
      "text",
      null,
      !isStudent,
      {
        inputmode: "numeric",
        maxlength: studentFields.maxLength,
        pattern: studentFields.pattern,
        title: "Enter 1 to " + studentFields.maxLength + " digits",
      },
    ],
    [
      "course",
      "Course or program",
      "select",
      choices("course", "Select a course", studentFields.courses),
      !isStudent,
    ],
    [
      "year_level",
      "Year level",
      "select",
      choices("year_level", "Select a year", studentFields.years),
      !isStudent,
    ],
  ];
}
function bindEditor() {
  const map = $("#floor-map .map-plot");
  if (!map) return;
  map.closest(".map").classList.add("layout-edit");
  const move = (el, x, y) => {
    const clamp = (n) => Math.round(Math.max(0, Math.min(100, n)) * 100) / 100;
    x = clamp(x);
    y = clamp(y);
    el.style.left = x + "%";
    el.style.top = y + "%";
    model.positions.set(el.dataset.kind + el.dataset.item, {
      kind: el.dataset.kind,
      id: el.dataset.item,
      position_x: x,
      position_y: y,
    });
  };
  for (const el of $$("[data-item]", map)) {
    el.tabIndex = 0;
    el.style.touchAction = "none";
    el.onpointerdown = (e) => {
      el.setPointerCapture(e.pointerId);
      e.preventDefault();
      el.focus();
    };
    el.onpointermove = (e) => {
      if (!el.hasPointerCapture(e.pointerId)) return;
      const r = map.getBoundingClientRect();
      move(el, ((e.clientX - r.left) * 100) / r.width, ((e.clientY - r.top) * 100) / r.height);
    };
    el.onpointerup = (e) => {
      if (el.hasPointerCapture(e.pointerId)) el.releasePointerCapture(e.pointerId);
    };
    el.onkeydown = (e) => {
      const offset = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
      if (offset) {
        e.preventDefault();
        move(el, parseFloat(el.style.left) + offset[0], parseFloat(el.style.top) + offset[1]);
      }
    };
  }
  $("#floor").disabled = true;
}
function editLayout(enable) {
  model.edit = enable;
  model.positions.clear();
  mountMap();
  renderEditorTools();
}
function renderEditorTools() {
  const tools = $("#editor-tools");
  tools.hidden = !$("#floor-map [data-item]");
  tools.innerHTML = model.edit
    ? '<p class="hint">Drag an item or move it with the arrow keys.</p>' +
      button("Save positions", "save-layout", "primary") +
      button("Discard", "discard-layout", "secondary", "", false)
    : button("Edit positions", "edit-layout", "secondary");
  writeState();
}
let settingsData,
  meData,
  charts = [];
const yesNo = [
  [1, "Yes"],
  [0, "No"],
];
const settingFields = [
  ["institution", "Institution name"],
  ...Object.entries({
    approval_required: "Require account approval",
    queue_enabled: "Enable waiting list",
  }).map(([k, l]) => [k, l, "select", yesNo]),
  ...Object.entries({
    hold_minutes: "Reservation hold (minutes)",
    session_minutes: "Session length (minutes)",
    claim_minutes: "Queue claim period (minutes)",
    extension_minutes: "Extension length (minutes)",
    max_extensions: "Extension request limit",
  }).map(([k, l]) => [k, l, "number"]),
];
const days = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
async function settingsPage() {
  settingsData = await api("settings");
  const data = settingsData;
  workspace.innerHTML =
    '<div class="split"><div>' +
    panel(
      "Library policies",
      settingFields
        .map(([k, l, t, o]) => kv(l, o ? (+data.settings[k] ? "Yes" : "No") : data.settings[k]))
        .join(""),
      button("Edit policies", "edit-settings", "secondary"),
    ) +
    "</div><div>" +
    panel(
      "Operating hours",
      data.hours
        .map(
          (h) =>
            '<div class="kv"><div><strong>' +
            days[h.day_of_week] +
            '</strong><p class="subtle">' +
            esc(h.display_hours) +
            "</p></div>" +
            button("Edit", "edit-hours", "secondary small", h.day_of_week) +
            "</div>",
        )
        .join(""),
    ) +
    panel(
      "Default librarian permissions",
      '<p class="muted">These settings apply to librarians without full management access.</p>' +
        (data.permissions.length ? data.permissions.map((p) => pill(p)).join(" ") : "<p>No permissions enabled.</p>"),
      button("Manage", "edit-permissions", "secondary"),
    ) +
    "</div></div>";
  writeState();
}
async function profilePage() {
  meData = await api("me");
  workspace.innerHTML =
    '<div class="split">' +
    panel(
      "Account details",
      identityFields()
        .map(([k, l]) => kv(l, meData[k] || "—"))
        .join("") + kv("Role", pretty(meData.role)),
      button("Edit profile", "edit-profile", "secondary"),
    ) +
    panel(
      "Account security",
      '<p class="muted">Changing your password signs out your other sessions.</p><div class="notice">' +
        button("Change password", "change-password", "secondary") +
        "</div>",
    ) +
    "</div>";
  writeState();
}
function reportParams() {
  return Object.fromEntries(new FormData($("#report-filter")));
}
let reportGeneration = 0;
async function loadReport(params = {}) {
  const generation = ++reportGeneration;
  const r = await api("reports", null, params);
  if (generation !== reportGeneration) return;
  const form = $("#report-filter");
  form.elements.from.value = r.from;
  form.elements.to.value = r.to;
  $("#report-summary").innerHTML = Object.entries(r.summary)
    .map(
      ([k, v]) =>
        '<div class="report-stat"><small>' + esc(k) + "</small><strong>" + esc(v) + "</strong></div>",
    )
    .join("");
  $("#report-download").innerHTML = ["csv", "pdf"]
    .map(
      (f) =>
        '<a class="secondary" href="' +
        esc(url("api/" + f, reportParams())) +
        '">' +
        ico("download") +
        f.toUpperCase() +
        "</a>",
    )
    .join("");
  icons();
  for (const chart of charts) chart.destroy();
  charts = [];
  const group = (obj, type, id, label, opts = {}) => {
    const entries = Object.entries(obj);
    const ctx = $("#chart-" + id);
    const empty = !entries.some(([, value]) => Number(value) > 0);
    const container = ctx.parentElement;
    container.classList.toggle("chart-empty", empty);
    ctx.hidden = empty;
    $(".chart-empty-message", container).hidden = !empty;
    if (empty) return;
    charts.push(
      new Chart(ctx, {
        type,
        data: {
          labels: entries.map(([k]) => (id === "hours" ? k.padStart(2, "0") + ":00" : pretty(k))),
          datasets: [
            {
              label,
              data: entries.map(([, v]) => v),
              backgroundColor: id === "status" ? ["#228250", "#bf4654", "#cf922e", "#8997a8"] : "#5786ca",
              borderColor: id === "trend" ? "#245bd3" : undefined,
              tension: 0.23,
            },
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: false,
          plugins: { legend: { display: id === "status", position: "bottom" } },
          ...opts,
        },
      }),
    );
  };
  group(r.trend, "line", "trend", "Recorded visits");
  group(r.hours, "bar", "hours", "Recorded seat-hours");
  group(Object.fromEntries(Object.entries(r.seats).slice(0, 15)), "bar", "seats", "Recorded visits", {
    indexAxis: "y",
  });
  group(r.status, "doughnut", "status", "Seats");
  $("#report-areas").innerHTML =
    Object.entries(r.areas)
      .map(([k, v]) => kv(k, v + " seat-hours"))
      .join("") || '<p class="muted">No recorded occupancy in this period.</p>';
}
async function reportsPage() {
  workspace.innerHTML =
    '<section class="panel"><form class="toolbar" id="report-filter"><label>From<input type="date" name="from" required></label><label>To<input type="date" name="to" required></label><label>Trend interval<select name="grain"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select></label><button class="primary">Apply</button><div class="controls" id="report-download"></div></form><div class="report-stats" id="report-summary"></div></section><p class="hint notice">Figures reflect recorded check-ins and check-outs. Librarians verify physical presence separately.</p><div class="chart-grid">' +
    [
      ["trend", "Visits over time"],
      ["hours", "Recorded occupancy by hour"],
      ["seats", "Most used seats"],
      ["status", "Current seat distribution"],
    ]
      .map(([k, l]) =>
        panel(
          l,
          '<div class="chart-box"><canvas role="img" aria-label="' +
            l +
            '" id="chart-' +
            k +
            '"></canvas><p class="chart-empty-message" hidden>' +
            (k === "status" ? "No seats configured." : "No recorded activity in this period.") +
            "</p></div>",
        ),
      )
      .join("") +
    '</div><div class="notice">' +
    panel("Recorded occupancy by area", '<div id="report-areas"></div>') +
    "</div>";
  $("#report-filter").onsubmit = async (e) => {
    e.preventDefault();
    try {
      await loadReport(reportParams());
    } catch (err) {
      message(err.message);
    }
  };
  await loadReport();
}
async function managementPage() {
  if (PAGE === "settings") return settingsPage();
  if (PAGE === "profile") return profilePage();
  if (PAGE === "reports") return reportsPage();
  if (PAGE === "inventory") {
    await getLayout();
    $("#page-actions").innerHTML = '<a class="secondary" href="#map-panel">' + ico("map") + "Floor plan</a>";
    workspace.innerHTML =
      collectionTabs(["seats", "floors", "areas", "elements"]) + recordShell() + mapPanel(true);
    editLayout(false);
    return setCollection(model.layout.floors.length ? "seats" : "floors");
  }
  if (PAGE === "history") {
    workspace.innerHTML = collectionTabs(["sessions", "reservations", "queue"]) + recordShell();
    return setCollection("sessions");
  }
  workspace.innerHTML = recordShell();
  const params = new URLSearchParams(location.search);
  await setCollection(PAGE, params.has("task") ? "task:" + params.get("task") : params.get("status") || "");
}
async function reloadManagement(action) {
  if (action === "layout" && PAGE === "inventory") editLayout(false);
  if (listKey) await loadRows();
  if (PAGE === "settings") await settingsPage();
  if (PAGE === "profile") await profilePage();
}
function syncRecordNotifications(s) {
  if (PAGE !== "notifications") return;
  const key = s.unread + ":" + (s.notices[0]?.id || 0);
  if (noticeVersion !== null && noticeVersion !== key) safeReload();
  noticeVersion = key;
}
document.addEventListener("click", (e) => {
  const tab = e.target.closest("[data-collection]");
  if (tab) {
    setCollection(tab.dataset.collection).catch((err) => message(err.message));
    return;
  }
  const el = e.target.closest("[data-act]");
  if (!el) return;
  const { act, id } = el.dataset;
  const row = listRows.find((r) => r.id == id);
  if (act === "detail" && row) {
    const accountName = row.first_name && row.first_name + " " + row.last_name;
    const headingField = ["seat_code", "student", "title", "name", "label"].find((key) => row[key]);
    const excluded = ["id", "user_id", "can_manage_library", headingField];
    if (accountName) excluded.push("first_name", "last_name", "role_id");
    if (listKey === "audit") excluded.push("status");
    const rowActions = actions(row);
    showDialog(
      row[headingField] || accountName || recordLabel(listKey) + " · " + id,
      Object.entries(row)
        .filter(([key]) => !excluded.includes(key))
        .map(([key, value]) => kv(columnLabel(key), key.endsWith("_at") ? dateTime(value) : (value ?? "—")))
        .join("") +
        (rowActions.length ? '<div class="dialog-actions">' + rowActions.join("") + "</div>" : ""),
    );
  }
  if (act === "add-record") recordForm();
  if (act === "edit-record" && row) recordForm(row);
  if (act === "archive")
    confirmAction(
      "Archive " + singular[listKey],
      { announcements: "announce", elements: "element" }[listKey] || singular[listKey],
      id,
      "Remove this record from active use?",
      { archive: "1" },
      true,
    );
  if (["end", "verify", "extend", "reject", "regenerate", "issue-reset"].includes(act))
    confirmAction(
      {
        end: "End session",
        verify: "Verify presence",
        extend: "Extend session",
        reject: "Decline extension",
        regenerate: "Rotate seat QR",
        "issue-reset": "Issue reset code",
      }[act],
      act,
      id,
      {
        end: "Confirm the student has vacated the seat.",
        verify: "Confirm you checked the student is present.",
        extend: "Approve further use of this seat.",
        reject: "Record why the request was declined.",
        regenerate: "The previous QR label will stop working. Print a new label after saving.",
        "issue-reset": "Verify the account holder’s identity before sharing a reset code.",
      }[act],
      {},
      true,
    );
  if (act === "read" || act === "read-all") mutate(act, act === "read" ? { id } : {});
  if (act === "edit-layout") editLayout(true);
  if (act === "discard-layout") editLayout(false);
  if (act === "save-layout") {
    if (!model.positions.size) {
      message("Move at least one item before saving.");
      return;
    }
    editForm(
      "Save floor plan",
      "layout",
      [reason],
      {},
      { floor_id: model.floor, items: [...model.positions.values()] },
      "Save positions",
    );
  }
  if (act === "edit-settings")
    editForm("Edit library policies", "settings", [...settingFields, reason], settingsData.settings);
  if (act === "edit-hours") {
    const day = settingsData.hours.find((h) => h.day_of_week == id);
    editForm(
      days[id] + " hours",
      "hours",
      [
        ["opening_time", "Opening time", "time"],
        ["closing_time", "Closing time", "time"],
        ["is_closed", "Closed all day", "select", yesNo],
        reason,
      ],
      { ...day, opening_time: day.opening_time.slice(0, 5), closing_time: day.closing_time.slice(0, 5) },
      { day_of_week: id },
    );
  }
  if (act === "edit-permissions") {
    const keys = ["operations", "reports", "audit"];
    editForm(
      "Default librarian permissions",
      "permissions",
      [...keys.map((k) => [k, pretty(k), "select", yesNo]), reason],
      Object.fromEntries(keys.map((k) => [k, settingsData.permissions.includes(k) ? 1 : 0])),
    );
  }
  if (act === "edit-profile") editForm("Edit profile", "profile", identityFields(student, meData), meData);
  if (act === "change-password")
    editForm(
      "Change password",
      "password",
      [
        ["current_password", "Current password", "password"],
        ["password", "New password", "password"],
        ["confirm_password", "Confirm password", "password"],
      ],
      {},
      {},
      "Change password",
      "Use 12–72 bytes with a letter and a number or symbol.",
    );
});
