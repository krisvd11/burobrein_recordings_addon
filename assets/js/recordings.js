jQuery(function ($) {
  function formatDuration(ms) {
    const totalSeconds = Math.max(0, Math.floor((parseInt(ms || 0, 10) || 0) / 1000));
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;

    return `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
  }

  function hideCursor($session) {
    $session.find("[data-recording-cursor]").removeClass("is-visible");
  }

  function setFrameLoading($session, isLoading) {
    $session.find(".brein-recordings-preview").toggleClass("is-loading", !!isLoading);
  }

  function getButtons($session) {
    return $session.find(".brein-recordings-timeline__btn").filter(function () {
      return $(this).is(":visible");
    });
  }

  function getActiveIndex($session) {
    const current = parseInt($session.attr("data-recording-current-index") || "0", 10);
    return Number.isNaN(current) ? 0 : current;
  }

  function setActiveIndex($session, index) {
    $session.attr("data-recording-current-index", String(index));
  }

  function updateProgressUi($session, index, offsetMs) {
    const $buttons = getButtons($session);
    const total = $buttons.length;
    const safeIndex = Math.max(0, Math.min(index, Math.max(0, total - 1)));
    const currentOffset = parseInt(offsetMs || $buttons.eq(safeIndex).data("offset-ms") || 0, 10) || 0;

    $session.find("[data-recording-progress]").val(safeIndex);
    $session.find("[data-recording-current-label]").text(formatDuration(currentOffset));
    $session.find("[data-recording-step-label]").text(`Step ${safeIndex + 1} of ${Math.max(total, 1)}`);
    setActiveIndex($session, safeIndex);
  }

  function markActive($button) {
    const $session = $button.closest("[data-recording-session]");
    const $buttons = getButtons($session);
    const buttonIndex = $buttons.index($button);
    $session.find(".brein-recordings-timeline__item").removeClass("is-active");
    $button.closest(".brein-recordings-timeline__item").addClass("is-active");
    updateProgressUi($session, buttonIndex < 0 ? 0 : buttonIndex, $button.data("offset-ms"));

    const itemEl = $button.closest(".brein-recordings-timeline__item").get(0);
    if (itemEl && typeof itemEl.scrollIntoView === "function") {
      itemEl.scrollIntoView({ block: "nearest", behavior: "smooth" });
    }
  }

  function showCursorAtPoint($session, x, y, viewportWidth, viewportHeight) {
    const $cursor = $session.find("[data-recording-cursor]").first();
    const $frame = $session.find("[data-recording-frame]").first();
    if (!$cursor.length || !$frame.length) {
      return;
    }

    const frameWidth = $frame.outerWidth() || viewportWidth || 1;
    const frameHeight = $frame.outerHeight() || viewportHeight || 1;
    const scaleX = viewportWidth > 0 ? frameWidth / viewportWidth : 1;
    const scaleY = viewportHeight > 0 ? frameHeight / viewportHeight : 1;
    const barHeight = $session.find(".brein-recordings-preview__bar").outerHeight() || 0;
    const frameWrapOffsetLeft = parseInt($frame.position().left || 0, 10);
    const frameWrapOffsetTop = parseInt($frame.position().top || 0, 10);

    $cursor
      .css({
        left: frameWrapOffsetLeft + Math.max(8, Math.round(x * scaleX)),
        top: frameWrapOffsetTop + barHeight + Math.max(8, Math.round(y * scaleY)),
      })
      .addClass("is-visible");
  }

  function animateScrollElement(scrollingElement, targetY, duration) {
    if (!scrollingElement) {
      return;
    }

    const startY = scrollingElement.scrollTop || 0;
    const delta = targetY - startY;
    const startTime = performance.now();
    const totalDuration = Math.max(150, duration || 320);

    const easeInOut = function (progress) {
      return progress < 0.5
        ? 4 * progress * progress * progress
        : 1 - Math.pow(-2 * progress + 2, 3) / 2;
    };

    const tick = function (now) {
      const elapsed = now - startTime;
      const progress = Math.min(elapsed / totalDuration, 1);
      const eased = easeInOut(progress);

      scrollingElement.scrollTop = Math.round(startY + (delta * eased));

      if (progress < 1) {
        window.requestAnimationFrame(tick);
      }
    };

    window.requestAnimationFrame(tick);
  }

  function performScroll(frameEl, scrollY, duration, attempt) {
    const tries = typeof attempt === "number" ? attempt : 0;

    try {
      const frameWindow = frameEl.contentWindow;
      const frameDoc = frameWindow.document;
      const scrollingElement = frameDoc.scrollingElement || frameDoc.documentElement || frameDoc.body;

      if (scrollingElement) {
        animateScrollElement(scrollingElement, scrollY, duration);
      } else {
        frameWindow.scrollTo(0, scrollY);
      }

      if (tries < 4) {
        window.setTimeout(function () {
          performScroll(frameEl, scrollY, duration, tries + 1);
        }, 100);
      }
    } catch (error) {
      // Ignore replay scroll failures.
    }
  }

  function showCursorOnElement($session, frameEl, selector) {
    if (!selector || !frameEl) {
      hideCursor($session);
      return;
    }

    try {
      const frameDoc = frameEl.contentWindow.document;
      const target = frameDoc.querySelector(selector);
      if (!target) {
        hideCursor($session);
        return;
      }

      target.scrollIntoView({ block: "center", inline: "center", behavior: "smooth" });
      target.style.outline = "3px solid rgb(54, 214, 206)";
      target.style.outlineOffset = "3px";

      window.setTimeout(function () {
        target.style.outline = "";
        target.style.outlineOffset = "";
      }, 1400);

      const rect = target.getBoundingClientRect();
      showCursorAtPoint(
        $session,
        rect.left + (rect.width / 2),
        rect.top + Math.min(rect.height / 2, 18),
        frameEl.clientWidth || rect.width || 1,
        frameEl.clientHeight || rect.height || 1
      );

      window.setTimeout(function () {
        hideCursor($session);
      }, 1200);
    } catch (error) {
      hideCursor($session);
    }
  }

  function hideIframeAdminBar(frameEl) {
    if (!frameEl || !frameEl.contentWindow) {
      return;
    }

    try {
      const frameDoc = frameEl.contentWindow.document;
      const adminBar = frameDoc.getElementById("wpadminbar");
      if (adminBar) {
        adminBar.style.display = "none";
      }

      const html = frameDoc.documentElement;
      const body = frameDoc.body;

      if (html) {
        html.style.setProperty("margin-top", "0", "important");
        html.style.setProperty("padding-top", "0", "important");
      }

      if (body) {
        body.style.setProperty("margin-top", "0", "important");
        body.style.setProperty("padding-top", "0", "important");
      }
    } catch (error) {
      // Ignore iframe styling failures.
    }
  }

  function runStepEffect($session, $button, nextDelay) {
    const $frame = $session.find("[data-recording-frame]").first();
    if (!$frame.length) {
      return;
    }

    const frameEl = $frame.get(0);
    const eventType = $button.data("event-type");
    const selector = $button.data("selector") || "";
    const scrollY = parseInt($button.data("scroll-y") || 0, 10);
    const x = parseInt($button.data("x") || 0, 10);
    const y = parseInt($button.data("y") || 0, 10);
    const viewportWidth = parseInt($button.data("viewport-width") || 0, 10);
    const viewportHeight = parseInt($button.data("viewport-height") || 0, 10);
    const transitionDuration = Math.max(120, Math.min(typeof nextDelay === "number" ? nextDelay : 320, 1200));

    try {
      if (eventType === "scroll") {
        performScroll(frameEl, scrollY, transitionDuration);
        hideCursor($session);
      } else if (eventType === "click") {
        showCursorOnElement($session, frameEl, selector);
      } else if (eventType === "mousemove") {
        showCursorAtPoint($session, x, y, viewportWidth, viewportHeight);
      } else {
        hideCursor($session);
      }
    } catch (error) {
      hideCursor($session);
    }
  }

  function applyStep($button, nextDelay) {
    const $session = $button.closest("[data-recording-session]");
    const $frame = $session.find("[data-recording-frame]").first();
    const $url = $session.find("[data-recording-url]").first();
    const nextUrl = $button.data("preview-url");

    markActive($button);

    if (nextUrl && $frame.length) {
      const currentSrc = $frame.attr("src") || "";
      if (currentSrc !== nextUrl) {
        $frame.data("pendingReplay", {
          button: $button,
          transitionDuration: nextDelay,
        });
        setFrameLoading($session, true);
        $frame.attr("src", nextUrl);
        $url.text(nextUrl);
        hideCursor($session);
        return;
      }

      $url.text(nextUrl);
    }

    runStepEffect($session, $button, nextDelay);
  }

  function stopPlayback($session) {
    const playId = $session.data("replayTimer");
    if (playId) {
      window.clearTimeout(playId);
      $session.removeData("replayTimer");
    }

    $session.attr("data-recording-playing", "0");
    $session.find("[data-recording-play]").text("Play Replay");
  }

  function startPlayback($session, startIndex) {
    const $buttons = getButtons($session);
    if (!$buttons.length) {
      return;
    }

    stopPlayback($session);
    $session.attr("data-recording-playing", "1");
    $session.find("[data-recording-play]").text("Pause");

    let index = Math.max(0, Math.min(startIndex, $buttons.length - 1));

    const run = function () {
      const refreshedButtons = getButtons($session);
      const $step = refreshedButtons.eq(index);
      if (!$step.length) {
        stopPlayback($session);
        return;
      }

      const currentTs = parseInt($step.data("timestamp-ms") || 0, 10);
      const nextTs = parseInt(refreshedButtons.eq(index + 1).data("timestamp-ms") || currentTs, 10);
      const delay = Math.max(16, nextTs - currentTs);

      applyStep($step, delay);
      index += 1;

      if (index >= refreshedButtons.length) {
        stopPlayback($session);
        return;
      }

      const timer = window.setTimeout(run, delay);
      $session.data("replayTimer", timer);
    };

    run();
  }

  $("#brein-recordings-clear").on("click", function () {
    const nonce = $(this).data("nonce");
    if (!window.confirm("Are you sure you want to clear all recordings?")) {
      return;
    }

    const $btn = $(this);
    const originalText = $btn.text();
    $btn.prop("disabled", true).text("Clearing...");

    $.post(ajaxurl, { action: "brein_clear_recordings", nonce: nonce })
      .done(function (resp) {
        if (resp && resp.success) {
          window.location.reload();
          return;
        }

        const msg = resp && resp.data && resp.data.message ? resp.data.message : "Something went wrong.";
        window.alert(msg);
      })
      .fail(function () {
        window.alert("Request failed.");
      })
      .always(function () {
        $btn.prop("disabled", false).text(originalText);
      });
  });

  $(document).on("click", ".brein-recordings-timeline__btn", function () {
    const $button = $(this);
    stopPlayback($button.closest("[data-recording-session]"));
    applyStep($button);
  });

  $(document).on("input", "[data-recording-progress]", function () {
    const $session = $(this).closest("[data-recording-session]");
    const $buttons = getButtons($session);
    const nextIndex = Math.max(0, Math.min(parseInt($(this).val() || 0, 10), Math.max(0, $buttons.length - 1)));

    stopPlayback($session);
    if ($buttons.eq(nextIndex).length) {
      applyStep($buttons.eq(nextIndex));
    }
  });

  $(document).on("click", "[data-recording-prev]", function () {
    const $session = $(this).closest("[data-recording-session]");
    const $buttons = getButtons($session);
    const currentIndex = getActiveIndex($session);
    stopPlayback($session);

    if ($buttons.eq(Math.max(0, currentIndex - 1)).length) {
      applyStep($buttons.eq(Math.max(0, currentIndex - 1)));
    }
  });

  $(document).on("click", "[data-recording-next]", function () {
    const $session = $(this).closest("[data-recording-session]");
    const $buttons = getButtons($session);
    const currentIndex = getActiveIndex($session);
    stopPlayback($session);

    if ($buttons.eq(Math.min($buttons.length - 1, currentIndex + 1)).length) {
      applyStep($buttons.eq(Math.min($buttons.length - 1, currentIndex + 1)));
    }
  });

  $(document).on("click", "[data-recording-play]", function () {
    const $session = $(this).closest("[data-recording-session]");
    if ($session.attr("data-recording-playing") === "1") {
      stopPlayback($session);
      return;
    }

    startPlayback($session, getActiveIndex($session));
  });

  $("[data-recording-frame]").on("load", function () {
    const $frame = $(this);
    const $session = $frame.closest("[data-recording-session]");
    setFrameLoading($session, false);
    hideIframeAdminBar(this);

    const pending = $frame.data("pendingReplay");
    if (!pending || !pending.button) {
      return;
    }

    $frame.removeData("pendingReplay");
    runStepEffect($session, pending.button, pending.transitionDuration);
  });

  $("[data-recording-session]").each(function () {
    const $session = $(this);
    const $buttons = getButtons($session);
    const total = Math.max(0, $buttons.length - 1);

    $session.find("[data-recording-progress]").attr("max", String(total)).val("0");
    $session.find("[data-recording-total-label]").text(formatDuration($buttons.eq(total).data("offset-ms") || 0));
    $session.find("[data-recording-duration-label]").text(formatDuration($buttons.eq(total).data("offset-ms") || 0));
    updateProgressUi($session, 0);

    if ($buttons.eq(0).length) {
      applyStep($buttons.eq(0));
    }
  });
});
