// Shows the timeline of one appointment (needs SweetAlert2 on the page)
const HIST_ICON = { created:"📝", accepted:"👍", declined:"❌", cancelled:"🚫", completed:"✅", rescheduled:"🔁", paid:"💰", no_show:"🚷" };
const HIST_NAME = { created:"Booked", accepted:"Accepted", declined:"Declined", cancelled:"Cancelled", completed:"Completed", rescheduled:"Rescheduled", paid:"Payment received", no_show:"No-show" };
const hEsc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));

async function showHistory(id) {
  try {
    const r = await fetch("history.php?id=" + encodeURIComponent(id));
    const d = await r.json();
    if (!d.ok) throw new Error(d.msg || "Failed");
    const rows = d.events.map(e =>
      '<div style="display:flex;gap:12px;padding:10px 0;border-bottom:1px solid rgba(0,0,0,.08)">' +
        '<div style="font-size:20px">' + (HIST_ICON[e.action] || "•") + '</div>' +
        '<div><div style="font-weight:600">' + hEsc(HIST_NAME[e.action] || e.action) + '</div>' +
        (e.details ? '<div style="font-size:13px;color:#555">' + hEsc(e.details) + '</div>' : '') +
        '<div style="font-size:12px;color:#8B717C">' + hEsc(e.at) + ' · ' + hEsc(e.actor || e.actor_role) + ' (' + hEsc(e.actor_role) + ')</div></div></div>'
    ).join("");
    Swal.fire({ title: "History: " + hEsc(d.service), html: '<div style="text-align:left;max-height:55vh;overflow:auto">' + rows + '</div>',
                confirmButtonColor: "#E88FA6", confirmButtonText: "Close", width: 520 });
  } catch (e) {
    Swal.fire({ icon: "error", title: "Could not load history", confirmButtonColor: "#E88FA6" });
  }
}
