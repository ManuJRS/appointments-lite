(function ($) {
  function toast($wrap, msg, ok = false) {
    const $t = $wrap.find("[data-toast]");
    $t.text(msg)
      .toggleClass("ok", ok)
      .toggleClass("bad", !ok)
      .removeAttr("hidden");
    setTimeout(() => $t.attr("hidden", true), 3500);
  }

  function ajax(action, data) {
    return $.post(APL.ajaxUrl, { action, nonce: APL.nonce, ...data });
  }

  function monthLabel(ym) {
    const [y, m] = ym.split("-").map(Number);
    const d = new Date(y, m - 1, 1);
    return d.toLocaleDateString("es-MX", { month: "long", year: "numeric" });
  }

  function buildCalendar($wrap, ym, days) {
    const [y, m] = ym.split("-").map(Number);
    const first = new Date(y, m - 1, 1);
    const startDay = (first.getDay() + 6) % 7;

    const totalDays = new Date(y, m, 0).getDate();

    let html = `<div class="apl-grid">
      <div class="apl-dow">L</div><div class="apl-dow">M</div><div class="apl-dow">X</div><div class="apl-dow">J</div><div class="apl-dow">V</div><div class="apl-dow">S</div><div class="apl-dow">D</div>`;

    for (let i = 0; i < startDay; i++)
      html += `<div class="apl-cell empty"></div>`;

    const map = new Map(days.map((d) => [d.date, d]));
    for (let day = 1; day <= totalDays; day++) {
      const dd = String(day).padStart(2, "0");
      const date = `${ym}-${dd}`;
      const info = map.get(date) || { availableCount: 0, isWorking: false };
      const has = info.availableCount > 0;
      const cls = [
        "apl-cell",
        info.isWorking ? "work" : "off",
        has ? "has" : "no",
      ].join(" ");

      html += `<button type="button" class="${cls}" data-date="${date}" ${has ? "" : "disabled"}>
        <span class="num">${day}</span>
        <span class="dot" aria-hidden="true"></span>
      </button>`;
    }

    html += `</div>`;
    $wrap.find("[data-calendar]").html(html);
    $wrap.find("[data-month-label]").text(monthLabel(ym));
  }

  function loadMonth($wrap, ym) {
    return ajax("apl_get_month", { ym }).then((res) => {
      if (!res.success)
        throw new Error(res.data?.message || "Error cargando mes");
      buildCalendar($wrap, ym, res.data.days);
      return res.data.days;
    });
  }

  function loadDaySlots($wrap, date) {
    $wrap.find("[data-slots-title]").text(`Horarios para ${date}`);
    $wrap
      .find("[data-slots-list]")
      .html(`<div class="apl-loading">Cargando horarios...</div>`);

    return ajax("apl_get_day_slots", { date }).then((res) => {
      if (!res.success)
        throw new Error(res.data?.message || "Error cargando horarios");
      const slots = res.data.slots || [];
      if (!slots.length) {
        $wrap
          .find("[data-slots-list]")
          .html(`<div class="apl-empty">No hay horarios disponibles.</div>`);
        return slots;
      }

const selected = $wrap.data("aplSelectedSlots") || [];
const selectedKeys = new Set(selected.map(x => x.slotKey));

const html = slots
  .map((s) => {
    const disabled = s.isBlocked ? "disabled" : "";
    const isSelected = selectedKeys.has(s.key);
    const cls = `apl-slot ${s.isBlocked ? "is-blocked" : ""} ${isSelected ? "is-selected" : ""}`;

          return `<button type="button" class="${cls}"
            ${disabled}
            data-slot-key="${s.key}"
            data-start="${s.start}"
            data-end="${s.end}">
            <span>${s.dayLabel}</span>
            <strong>${s.timeLabel}</strong>
            <em>${s.isBlocked ? "Ocupado" : "Reservar"}</em>
          </button>`;
        })
        .join("");

      $wrap.find("[data-slots-list]").html(html);
      // reset selection + hide CTA

      // Mantén las selecciones guardadas (paquete)
      // y solo refresca el CTA según el estado actual
      if (($wrap.data("aplSelectedSlots") || []).length) {
        $wrap.find(".apl-actions").removeAttr("hidden");
        refreshCTA($wrap);
      } else {
        $wrap.find(".apl-actions").attr("hidden", true);
        $wrap.find(".apl-reserve-btn").prop("disabled", true).text("Selecciona un horario");
      }

      renderSelectedList($wrap);


      return slots;
    });
  }

  function loadPreview($wrap) {
    const previewCount = Number($wrap.data("preview")) || 6;
    const now = new Date();
    let collected = [];

    function fmt(d) {
      const y = d.getFullYear();
      const m = String(d.getMonth() + 1).padStart(2, "0");
      const day = String(d.getDate()).padStart(2, "0");
      return `${y}-${m}-${day}`;
    }

    function step(i) {
      if (collected.length >= previewCount || i > 20) {
        if (!collected.length) {
          $wrap
            .find("[data-preview-list]")
            .html(`<div class="apl-empty">Sin horarios próximos.</div>`);
          return;
        }
        const html = collected
          .slice(0, previewCount)
          .map(
            (s) => `
          <div class="apl-preview-item">
            <span>${s.dayLabel}</span>
            <strong>${s.timeLabel}</strong>
          </div>
        `,
          )
          .join("");
        $wrap.find("[data-preview-list]").html(html);
        return;
      }

      const d = new Date(now);
      d.setDate(now.getDate() + i);
      const date = fmt(d);

      ajax("apl_get_day_slots", { date }).then((res) => {
        if (res.success) {
          (res.data.slots || []).forEach((s) => collected.push(s));
        }
        step(i + 1);
      });
    }

    $wrap
      .find("[data-preview-list]")
      .html(`<div class="apl-loading">Cargando...</div>`);
    step(0);
  }

  function isPackageMode($wrap) {
  return $wrap.find(".apl-package-mode").is(":checked");
}
function ymFromStartLocal(startLocal) {
  // startLocal viene en formato tipo "YYYY-MM-DD ..." o ISO "YYYY-MM-DDTHH:mm..."
  return String(startLocal).slice(0, 7); // "YYYY-MM"
}

function weekKeyFromStartLocal(startLocal) {
  // Calcula la semana usando lunes como inicio (ISO-like)
  const datePart = String(startLocal).slice(0, 10); // "YYYY-MM-DD"
  const [y, m, d] = datePart.split("-").map(Number);
  const dt = new Date(y, m - 1, d);

  // Normaliza a medianoche
  dt.setHours(0, 0, 0, 0);

  // Lleva la fecha al lunes de esa semana
  const day = dt.getDay(); // 0=Dom, 1=Lun...
  const diffToMonday = (day + 6) % 7; // Lun=0, Mar=1 ... Dom=6
  dt.setDate(dt.getDate() - diffToMonday);

  // Regresa un key estable por semana: "YYYY-MM-DD" del lunes
  const yy = dt.getFullYear();
  const mm = String(dt.getMonth() + 1).padStart(2, "0");
  const dd = String(dt.getDate()).padStart(2, "0");
  return `${yy}-${mm}-${dd}`; // monday date
}


function getSelectedSlots($wrap) {
  return $wrap.data("aplSelectedSlots") || [];
}

function setSelectedSlots($wrap, slots) {
  $wrap.data("aplSelectedSlots", slots);
}

function refreshCTA($wrap) {
  const pkg = isPackageMode($wrap);
  const slots = getSelectedSlots($wrap);
  const $btn = $wrap.find(".apl-reserve-btn");

  $wrap.find(".apl-actions").removeAttr("hidden");

  if (pkg) {
    $btn.prop("disabled", slots.length !== 4);
    $btn.text(
  slots.length === 4
    ? "Reservar paquete (4 clases)"
    : `Selecciona 4 horarios (1 por semana) (${slots.length}/4)`
);
  } else {
    $btn.prop("disabled", slots.length !== 1);
    $btn.text(slots.length === 1 ? "Reservar sesión" : "Selecciona un horario");
  }
}

function formatSlotLabel(slot) {
  // slot.startLocal: "YYYY-MM-DD HH:mm" o ISO
  const datePart = String(slot.startLocal).slice(0, 10);
  const timePart = String(slot.startLocal).slice(11, 16);

  // Si tu startLocal es "YYYY-MM-DD HH:mm", slice(11,16) funciona igual.
  // Si no trae hora, caerá a vacío.
  const [y, m, d] = datePart.split("-").map(Number);
  const dt = new Date(y, (m || 1) - 1, d || 1);

  const prettyDate = dt.toLocaleDateString("es-MX", {
    weekday: "short",
    day: "2-digit",
    month: "short",
  });

  return `${prettyDate} ${timePart}`.trim();
}

function renderSelectedList($wrap) {
  const slots = getSelectedSlots($wrap);
  const $box = $wrap.find(".apl-selected-wrap");
  const $list = $wrap.find(".apl-selected-list");
  const $count = $wrap.find(".apl-selected-count");

  if (!slots.length) {
    $box.attr("hidden", true);
    $list.empty();
    $count.text("");
    return;
  }

  $box.removeAttr("hidden");

  const pkg = isPackageMode($wrap);
  $count.text(pkg ? `(${slots.length}/4)` : `(${slots.length})`);

  // Ordenar por fecha/hora
  const ordered = [...slots].sort((a, b) => String(a.startLocal).localeCompare(String(b.startLocal)));

  const html = ordered
    .map(
      (s) => `
      <li class="apl-selected-item" data-slot-key="${s.slotKey}">
        <span class="apl-selected-label">${formatSlotLabel(s)}</span>
        <button type="button" class="apl-selected-remove" aria-label="Quitar">Quitar</button>
      </li>
    `,
    )
    .join("");

  $list.html(html);
}



function holdAndCheckout($wrap, slots) {
  const pkg = isPackageMode($wrap);
console.log("APL payload slots:", slots);

  return ajax("apl_hold_and_checkout", {
    is_package: pkg ? 1 : 0,
    slots: JSON.stringify(slots), // enviamos array
  }).then((res) => {
    if (!res.success) throw new Error(res.data?.message || "No se pudo reservar");
    window.location.href = res.data.checkoutUrl;
  });
}


  $(document).on("click", ".apl-toggle", function () {
    const $wrap = $(this).closest(".apl-wrap");
    const expanded = $(this).attr("aria-expanded") === "true";
    $(this).attr("aria-expanded", String(!expanded));

    const $exp = $wrap.find(".apl-expanded");
    if (expanded) $exp.attr("hidden", true);
    else $exp.removeAttr("hidden");
  });

  $(document).on("click", ".apl-month-prev, .apl-month-next", function () {
    const $wrap = $(this).closest(".apl-wrap");
    const ym = $wrap.data("ym");
    const [y, m] = ym.split("-").map(Number);
    const dir = $(this).hasClass("apl-month-next") ? 1 : -1;
    const d = new Date(y, m - 1 + dir, 1);
    const newYm = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
    $wrap.data("ym", newYm);

    loadMonth($wrap, newYm).catch((e) => toast($wrap, e.message));
  });

  $(document).on("click", ".apl-cell.has", function () {
    const $wrap = $(this).closest(".apl-wrap");
    const date = $(this).data("date");
    $wrap.find(".apl-cell.is-selected").removeClass("is-selected");
  $(this).addClass("is-selected");

  loadDaySlots($wrap, date).catch((e) => toast($wrap, e.message));
  });

$(document).on("click", ".apl-slot", function () {
  if (this.disabled) return;

  const $wrap = $(this).closest(".apl-wrap");
  const pkg = isPackageMode($wrap);

  const slot = {
    slotKey: $(this).data("slot-key"),
    startLocal: $(this).data("start"),
    endLocal: $(this).data("end"),
  };

  let selected = getSelectedSlots($wrap);

  if (!pkg) {
    // modo normal: solo 1
    selected = [slot];
    $wrap.find(".apl-slot.is-selected").removeClass("is-selected");
    $(this).addClass("is-selected");
  } else {
    // modo paquete: toggle hasta 4
    const idx = selected.findIndex((s) => s.slotKey === slot.slotKey);

    if (idx >= 0) {
      selected.splice(idx, 1);
      $(this).removeClass("is-selected");
    } else {
      if (selected.length >= 4) {
        toast($wrap, "Solo puedes seleccionar 4 horarios para el paquete.");
        return;
      }
      // regla 1: mismo mes
if (selected.length > 0) {
  const baseYm = ymFromStartLocal(selected[0].startLocal);
  const thisYm = ymFromStartLocal(slot.startLocal);

  if (thisYm !== baseYm) {
    toast($wrap, "El paquete debe ser dentro del mismo mes.");
    return;
  }
}

// regla 2: 1 por semana
const newWeekKey = weekKeyFromStartLocal(slot.startLocal);
const weekAlreadyUsed = selected.some((s) => weekKeyFromStartLocal(s.startLocal) === newWeekKey);

if (weekAlreadyUsed) {
  toast($wrap, "Solo puedes elegir 1 clase por semana en el paquete.");
  return;
}

      selected.push(slot);
      $(this).addClass("is-selected");
    }
  }

  setSelectedSlots($wrap, selected);

  // show CTA + refresh label/disabled state
  $wrap.find(".apl-actions").removeAttr("hidden");
  refreshCTA($wrap);
  renderSelectedList($wrap);
});


$(document).on("click", ".apl-reserve-btn", function () {
  const $btn = $(this);
  const $wrap = $btn.closest(".apl-wrap");
  const pkg = isPackageMode($wrap);
  const slots = getSelectedSlots($wrap);

  if (!pkg && slots.length !== 1) {
    toast($wrap, "Selecciona un horario primero.");
    return;
  }
  if (pkg && slots.length !== 4) {
    toast($wrap, "Selecciona 4 horarios para el paquete.");
    return;
  }

  $btn.prop("disabled", true).text("Redirigiendo...");

  holdAndCheckout($wrap, slots)
    .catch((e) => {
      toast($wrap, e.message);
      $btn.prop("disabled", false);
      refreshCTA($wrap);
    });
});


$(document).on("change", ".apl-package-mode", function () {
  const $wrap = $(this).closest(".apl-wrap");
  setSelectedSlots($wrap, []);
  $wrap.find(".apl-slot.is-selected").removeClass("is-selected");
  $wrap.find(".apl-actions").attr("hidden", true);
  $wrap.find(".apl-reserve-btn").prop("disabled", true).text("Selecciona un horario");
  renderSelectedList($wrap);
});

$(document).on("click", ".apl-selected-remove", function () {
  const $wrap = $(this).closest(".apl-wrap");
  const slotKey = $(this).closest(".apl-selected-item").data("slot-key");

  let selected = getSelectedSlots($wrap);
  selected = selected.filter((s) => s.slotKey !== slotKey);

  setSelectedSlots($wrap, selected);

  // sincroniza UI: desmarcar el slot si está visible en la lista actual
  $wrap.find(`.apl-slot[data-slot-key="${slotKey}"]`).removeClass("is-selected");

  // refresca CTA y lista
  if (selected.length) {
    $wrap.find(".apl-actions").removeAttr("hidden");
  } else {
    $wrap.find(".apl-actions").attr("hidden", true);
    $wrap.find(".apl-reserve-btn").prop("disabled", true).text("Selecciona un horario");
  }

  refreshCTA($wrap);
  renderSelectedList($wrap);
});





  $(function () {
    $(".apl-wrap").each(function () {
      const $wrap = $(this);
      const ym = $wrap.data("ym");
      loadPreview($wrap);
      loadMonth($wrap, ym).catch((e) => toast($wrap, e.message));
    });
  });
})(jQuery);
