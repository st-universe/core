window.assetUrl ??= (url) => url;

var spacecraftid = null;
var sstr = null;
var tachyonFresh = false;
function setSpacecraftIdAndSstr(id, sessionString) {
  spacecraftid = id;
  sstr = sessionString;
}

function setTachyonFresh(fresh) {
  tachyonFresh = fresh;
}
function moveToPosition(posx, posy) {
  if (!posx || !posy || !sstr || !spacecraftid) {
    return;
  }
  actionToInnerContent(
    "B_MOVE",
    `id=${spacecraftid}&posx=${posx}&posy=${posy}&sstr=${sstr}`
  );
}

function moveInDirection(action) {
  amount = document.shipform.navapp.value;
  actionToInnerContent(
    action,
    `id=${spacecraftid}&navapp=${amount}&sstr=${sstr}`
  );
}

var lastPosition = "";

function focusNavApplet() {
  lastPosition = document.shipform.navapp.value;
  document.shipform.navapp.value = "";
}

function blurNavApplet() {
  if (document.shipform.navapp.value != "") {
    return;
  }
  document.shipform.navapp.value = lastPosition;
}

function showALvlWindow(element) {
  updatePopupAtElement(element, "?id=" + spacecraftid + "&SHOW_ALVL=1");
}

function showETransferWindow(element, target) {
  updatePopupAtElement(element,
    "?id=" + spacecraftid + "&SHOW_ETRANSFER=1&target=" + target
  );
}

function showSelfdestructWindow(element, target) {
  var pos = findObject(element);
  updatePopup(
    "?id=" + spacecraftid + "&SHOW_SELFDESTRUCT_AJAX=1&target=" + target,
    300, pos[0] - 300, pos[1], false
  );
}
function showScanWindow(element, spacecraftid, target) {
  updatePopupAtElement(element, "?id=" + spacecraftid + "&SHOW_SCAN=1&target=" + target);
}

function showBorgSphereWindow(element, source, target) {
  updatePopupAtElement(element, '?SHOW_BORG_SPHERE=1&id=' + source + '&target=' + target);
}
function showSectorScanWindow(obj, x, y, sysid, loadSystemSensorScan) {
  var pos = findObject(obj);
  if (x && y) {
    updatePopup(
      "station.php?id=" +
      spacecraftid +
      "&SHOW_SENSOR_SCAN=1&x=" +
      x +
      "&y=" +
      y +
      "&systemid=" +
      sysid,
      800, pos[0] - 250, pos[1] - 250, false
    );
    if (loadSystemSensorScan) {
      ajax_update(
        "systemsensorscan",
        "station.php?id=" +
        spacecraftid +
        "&SHOW_SYSTEM_SENSOR_SCAN=1&x=" +
        x +
        "&y=" +
        y +
        (tachyonFresh ? "&tf=1" : "")
      );
    }
  } else {
    updatePopup("?id=" + spacecraftid + "&SHOW_SECTOR_SCAN=1",
      800, pos[0] - 250, pos[1] - 250, false
    );
  }
}
function openStarMap(obj, id) {
  var pos = findObject(obj);
  updatePopup("starmap.php?SHOW_STARMAP_POSITION=1&id=" + id,
    700, pos[0] + 300, pos[1] + 50, false
  );
}

storageTimer = null;
function openStorageInit(element, id) {
  if (isPopupOpen() && getCurrentPopupType() !== 'storage') {
    return;
  }

  storageTimer = setTimeout(() => openStorage(element, id), 1000); //wait 1 second
  closeAjaxCallbacks.push(() => {
    clearTimeout(storageTimer);
  });
  element.onmouseout = function () {
    clearTimeout(storageTimer);
  }; //remove timer
}
function openStorage(element, id) {
  if (isPopupOpen() && getCurrentPopupType() !== 'storage') {
    return;
  }

  updatePopupAtElement(element, "?SHOW_SPACECRAFTSTORAGE=1&id=" + id, null, 'storage');
}
function closeStorage() {
  clearTimeout(storageTimer);

  if (getCurrentPopupType() === 'storage') {
    closeAjaxWindow();
  }
}
function showSpacecraftDetails(element, id) {
  updatePopupAtElement(element, "?SHOW_SPACECRAFTDETAILS=1&id=" + id);
}
var crewAssignmentScrollTop = 0;
var crewAssignmentDraggedCrewId = null;
var crewAssignmentPointerDrag = null;
var crewAssignmentPointerPreparation = null;
var crewAssignmentMobileSelection = null;
var crewAssignmentAutoScrollFrame = null;
var crewAssignmentIgnoreClickUntil = 0;
var crewAssignmentSaving = false;

function showCrewAssignmentManagement(id) {
  var width = Math.min(900, Math.max(280, window.innerWidth - 12));
  updatePopup("?SHOW_CREW_ASSIGNMENT_MANAGEMENT=1&id=" + id, width, null, null, true, false);
}

function showSpacecraftDetailsFromCrewManagement(id) {
  cancelCrewAssignmentInteraction();
  updatePopup("?SHOW_SPACECRAFTDETAILS=1&id=" + id, null, null, null, true, false);
}

function initializeCrewAssignmentManagement() {
  var root = document.getElementById("crewAssignmentManagement");
  if (!root) {
    return;
  }

  var scrollContainer = root.querySelector(".crew-assignment-management-scroll");
  if (scrollContainer && crewAssignmentScrollTop > 0) {
    scrollContainer.scrollTop = crewAssignmentScrollTop;
    crewAssignmentScrollTop = 0;
  }

  closeAjaxCallbacks.push(cancelCrewAssignmentInteraction);
}

function startCrewAssignmentDrag(event, element) {
  crewAssignmentDraggedCrewId = element.dataset.crewId;
  if (event.dataTransfer) {
    try {
      event.dataTransfer.effectAllowed = "move";
      event.dataTransfer.setData("text/plain", crewAssignmentDraggedCrewId);
    } catch (error) {
    }
  }
  element.classList.add("crew-assignment-card-dragging");
  var root = element.closest(".crew-assignment-management");
  if (root !== null) {
    root.classList.add("crew-assignment-dragging");
  }
}

function endCrewAssignmentDrag(element) {
  crewAssignmentDraggedCrewId = null;
  element.classList.remove("crew-assignment-card-dragging");
  var root = element.closest(".crew-assignment-management");
  if (root !== null) {
    root.classList.remove("crew-assignment-dragging");
    clearCrewAssignmentDropTargets(root);
  }
}

function allowCrewAssignmentDrop(event) {
  event.preventDefault();
  event.stopPropagation();
  event.currentTarget.classList.add("crew-assignment-drop-active");
  scrollCrewAssignmentManagement(event);
}

function leaveCrewAssignmentDrop(event) {
  if (!event.currentTarget.contains(event.relatedTarget)) {
    event.currentTarget.classList.remove("crew-assignment-drop-active");
  }
}

function dropCrewAssignment(event, element) {
  event.preventDefault();
  event.stopPropagation();
  element.classList.remove("crew-assignment-drop-active");

  var crewId = getCrewAssignmentDraggedCrewId();
  if (crewId && (element.closest(".crew-transfer-management") !== null || canAssignCrewToSlot(crewId, element))) {
    saveCrewAssignment(crewId, element.dataset.crewSlot, undefined, element);
  }
}

function allowCrewAssignmentSwap(event, element) {
  event.preventDefault();
  event.stopPropagation();
  element.classList.add("crew-assignment-swap-active");
  scrollCrewAssignmentManagement(event);
}

function leaveCrewAssignmentSwap(event, element) {
  if (!element.contains(event.relatedTarget)) {
    element.classList.remove("crew-assignment-swap-active");
  }
}

function dropCrewAssignmentOnCard(event, element) {
  event.preventDefault();
  event.stopPropagation();
  element.classList.remove("crew-assignment-swap-active");

  var crewId = getCrewAssignmentDraggedCrewId();
  if (crewId && crewId !== element.dataset.crewId) {
    saveCrewAssignment(crewId, element.dataset.crewSlot, element.dataset.crewId);
  }
}

function getCrewAssignmentDraggedCrewId() {
  return crewAssignmentDraggedCrewId;
}

function startCrewAssignmentPointerDrag(event, element) {
  setCrewAssignmentPointerType(element, event.pointerType);

  if (
    event.pointerType === "mouse"
    || event.isPrimary === false
    || crewAssignmentPointerDrag !== null
    || crewAssignmentPointerPreparation !== null
  ) {
    return;
  }

  var preparation = {
    crewId: element.dataset.crewId,
    root: element.closest(".crew-assignment-management"),
    source: element,
    pointerId: event.pointerId,
    clientX: event.clientX,
    clientY: event.clientY,
    timeout: null
  };
  crewAssignmentPointerPreparation = preparation;
  preparation.timeout = setTimeout(function () {
    if (
      crewAssignmentPointerPreparation !== preparation
      || preparation.root === null
      || !preparation.source.isConnected
    ) {
      return;
    }

    preparation.source.setPointerCapture(preparation.pointerId);
    clearCrewAssignmentMobileSelection();
    crewAssignmentPointerDrag = {
      crewId: preparation.crewId,
      root: preparation.root,
      source: preparation.source,
      pointerId: preparation.pointerId,
      target: null,
      lastClientX: preparation.clientX,
      lastClientY: preparation.clientY
    };
    crewAssignmentPointerDrag.source.classList.add("crew-assignment-card-dragging");
    crewAssignmentPointerDrag.root.classList.add("crew-assignment-dragging");
    crewAssignmentPointerPreparation = null;
    updateCrewAssignmentPointerTarget(preparation);
  }, 250);
}

function moveCrewAssignmentPointerDrag(event) {
  if (crewAssignmentPointerDrag === null) {
    if (
      crewAssignmentPointerPreparation !== null
      && event.pointerId === crewAssignmentPointerPreparation.pointerId
      && (
        Math.abs(event.clientX - crewAssignmentPointerPreparation.clientX) > 12
        || Math.abs(event.clientY - crewAssignmentPointerPreparation.clientY) > 12
      )
    ) {
      clearCrewAssignmentPointerPreparation();
    }
    return;
  }

  if (event.pointerId !== crewAssignmentPointerDrag.pointerId) {
    return;
  }

  event.preventDefault();
  updateCrewAssignmentPointerTarget(event);
}

function endCrewAssignmentPointerDrag(event) {
  if (crewAssignmentPointerDrag === null) {
    if (
      crewAssignmentPointerPreparation !== null
      && event.pointerId === crewAssignmentPointerPreparation.pointerId
    ) {
      clearCrewAssignmentPointerPreparation();
    }
    return;
  }

  if (event.pointerId !== crewAssignmentPointerDrag.pointerId) {
    return;
  }

  event.preventDefault();
  var target = crewAssignmentPointerDrag.target;
  var crewId = crewAssignmentPointerDrag.crewId;
  clearCrewAssignmentPointerDrag();
  crewAssignmentIgnoreClickUntil = Date.now() + 400;

  if (target !== null) {
    if (target.type === "swap") {
      saveCrewAssignment(crewId, target.element.dataset.crewSlot, target.element.dataset.crewId);
    } else {
      saveCrewAssignment(crewId, target.element.dataset.crewSlot, undefined, target.element);
    }
  }
}

function cancelCrewAssignmentPointerDrag(event) {
  if (
    crewAssignmentPointerPreparation !== null
    && (event === undefined || event.pointerId === crewAssignmentPointerPreparation.pointerId)
  ) {
    clearCrewAssignmentPointerPreparation();
  }

  if (
    crewAssignmentPointerDrag !== null
    && (event === undefined || event.pointerId === crewAssignmentPointerDrag.pointerId)
  ) {
    clearCrewAssignmentPointerDrag();
  }
}

function updateCrewAssignmentPointerTarget(event) {
  crewAssignmentPointerDrag.lastClientX = event.clientX;
  crewAssignmentPointerDrag.lastClientY = event.clientY;
  updateCrewAssignmentPointerTargetAt(event.clientX, event.clientY);
  startCrewAssignmentAutoScroll();
}

function updateCrewAssignmentPointerTargetAt(clientX, clientY) {
  if (crewAssignmentPointerDrag === null) {
    return;
  }

  var element = document.elementFromPoint(clientX, clientY);
  var target = null;

  if (element !== null) {
    var card = element.closest(".crew-assignment-card");
    if (card !== null) {
      if (card !== crewAssignmentPointerDrag.source) {
        target = { element: card, type: "swap" };
      }
    } else {
      var insertZone = element.closest(".crew-assignment-insert-zone");
      var dropzone = insertZone === null
        ? element.closest(".crew-assignment-dropzone")
        : insertZone;

      if (dropzone !== null && canAssignCrewToSlot(crewAssignmentPointerDrag.crewId, dropzone)) {
        target = { element: dropzone, type: "slot" };
      }
    }
  }

  if (!isSameCrewAssignmentPointerTarget(crewAssignmentPointerDrag.target, target)) {
    if (crewAssignmentPointerDrag.target !== null) {
      removeCrewAssignmentPointerTargetClass(crewAssignmentPointerDrag.target);
    }
    if (target !== null) {
      addCrewAssignmentPointerTargetClass(target);
    }
    crewAssignmentPointerDrag.target = target;
  }
}

function isSameCrewAssignmentPointerTarget(first, second) {
  return first === second
    || (first !== null && second !== null && first.element === second.element && first.type === second.type);
}

function addCrewAssignmentPointerTargetClass(target) {
  target.element.classList.add(
    target.type === "swap" ? "crew-assignment-swap-active" : "crew-assignment-drop-active"
  );
}

function removeCrewAssignmentPointerTargetClass(target) {
  target.element.classList.remove(
    target.type === "swap" ? "crew-assignment-swap-active" : "crew-assignment-drop-active"
  );
}

function canAssignCrewToSlot(crewId, target) {
  var transferRoot = target.closest(".crew-transfer-management");
  if (transferRoot !== null) {
    return getIndividualCrewTransferError(transferRoot, getIndividualCrewTransferMoves(transferRoot, crewId, target)) === null;
  }

  var dropzone = target.closest(".crew-assignment-dropzone");
  if (dropzone === null || !dropzone.dataset.capacity) {
    return true;
  }

  var root = dropzone.closest(".crew-assignment-management");
  var card = root === null
    ? null
    : root.querySelector('.crew-assignment-card[data-crew-id="' + crewId + '"]');
  if (card !== null && card.parentElement === dropzone) {
    return true;
  }

  return dropzone.querySelectorAll(".crew-assignment-card").length < Number(dropzone.dataset.capacity);
}

function clearCrewAssignmentPointerDrag() {
  stopCrewAssignmentAutoScroll();
  if (crewAssignmentPointerDrag.target !== null) {
    removeCrewAssignmentPointerTargetClass(crewAssignmentPointerDrag.target);
  }
  if (crewAssignmentPointerDrag.source.hasPointerCapture(crewAssignmentPointerDrag.pointerId)) {
    crewAssignmentPointerDrag.source.releasePointerCapture(crewAssignmentPointerDrag.pointerId);
  }
  crewAssignmentPointerDrag.source.classList.remove("crew-assignment-card-dragging");
  crewAssignmentPointerDrag.root.classList.remove("crew-assignment-dragging");
  crewAssignmentPointerDrag = null;
}

function clearCrewAssignmentPointerPreparation() {
  if (crewAssignmentPointerPreparation === null) {
    return;
  }

  clearTimeout(crewAssignmentPointerPreparation.timeout);
  crewAssignmentPointerPreparation = null;
}

function startCrewAssignmentAutoScroll() {
  if (crewAssignmentAutoScrollFrame !== null || crewAssignmentPointerDrag === null) {
    return;
  }

  crewAssignmentAutoScrollFrame = requestAnimationFrame(scrollCrewAssignmentDuringPointerDrag);
}

function scrollCrewAssignmentDuringPointerDrag() {
  crewAssignmentAutoScrollFrame = null;
  if (crewAssignmentPointerDrag === null) {
    return;
  }

  var scrollContainer = crewAssignmentPointerDrag.root.querySelector(".crew-assignment-management-scroll");
  var bounds = scrollContainer.getBoundingClientRect();
  var scrollAmount = getCrewAssignmentAutoScrollAmount(crewAssignmentPointerDrag.lastClientY, bounds);
  if (scrollAmount === 0) {
    return;
  }

  var previousScrollTop = scrollContainer.scrollTop;
  scrollContainer.scrollTop += scrollAmount;
  if (scrollContainer.scrollTop === previousScrollTop) {
    return;
  }

  updateCrewAssignmentPointerTargetAt(
    crewAssignmentPointerDrag.lastClientX,
    crewAssignmentPointerDrag.lastClientY
  );
  startCrewAssignmentAutoScroll();
}

function getCrewAssignmentAutoScrollAmount(clientY, bounds) {
  var edgeSize = Math.min(80, bounds.height / 3);
  if (clientY < bounds.top + edgeSize) {
    var topDistance = Math.min(edgeSize, bounds.top + edgeSize - clientY);
    return -Math.ceil(4 + 20 * topDistance / edgeSize);
  }
  if (clientY > bounds.bottom - edgeSize) {
    var bottomDistance = Math.min(edgeSize, clientY - (bounds.bottom - edgeSize));
    return Math.ceil(4 + 20 * bottomDistance / edgeSize);
  }

  return 0;
}

function stopCrewAssignmentAutoScroll() {
  if (crewAssignmentAutoScrollFrame === null) {
    return;
  }

  cancelAnimationFrame(crewAssignmentAutoScrollFrame);
  crewAssignmentAutoScrollFrame = null;
}

function scrollCrewAssignmentManagement(event) {
  var root = document.getElementById("crewAssignmentManagement");
  if (root === null) {
    return;
  }

  var scrollContainer = root.querySelector(".crew-assignment-management-scroll");
  var bounds = scrollContainer.getBoundingClientRect();
  if (event.clientY < bounds.top + 50) {
    scrollContainer.scrollTop -= 20;
  } else if (event.clientY > bounds.bottom - 50) {
    scrollContainer.scrollTop += 20;
  }
}

function setCrewAssignmentPointerType(element, pointerType) {
  var root = element.closest(".crew-assignment-management");
  if (root === null) {
    return;
  }

  root.dataset.crewAssignmentPointerType = pointerType;
  root.classList.toggle(
    "crew-assignment-touch-input",
    pointerType === "touch" || pointerType === "pen"
  );
}

function isCrewAssignmentTouchInput(root) {
  return root !== null
    && (root.dataset.crewAssignmentPointerType === "touch" || root.dataset.crewAssignmentPointerType === "pen");
}

function selectCrewAssignmentForTouch(event, element) {
  var root = element.closest(".crew-assignment-management");
  if (
    !isCrewAssignmentTouchInput(root)
    || crewAssignmentSaving
    || crewAssignmentPointerDrag !== null
    || crewAssignmentPointerPreparation !== null
    || Date.now() < crewAssignmentIgnoreClickUntil
  ) {
    return;
  }

  event.preventDefault();
  event.stopPropagation();

  if (crewAssignmentMobileSelection === null) {
    setCrewAssignmentMobileSelection(element);
    return;
  }

  if (crewAssignmentMobileSelection.source === element) {
    clearCrewAssignmentMobileSelection();
    return;
  }

  var crewId = crewAssignmentMobileSelection.crewId;
  clearCrewAssignmentMobileSelection();
  saveCrewAssignment(crewId, element.dataset.crewSlot, element.dataset.crewId);
}

function setCrewAssignmentMobileSelection(element) {
  var root = element.closest(".crew-assignment-management");
  if (root === null) {
    return;
  }

  crewAssignmentMobileSelection = {
    crewId: element.dataset.crewId,
    source: element,
    root: root
  };
  element.classList.add("crew-assignment-card-selected");
  root.classList.add("crew-assignment-selecting");

  root.querySelectorAll(".crew-assignment-insert-zone").forEach(function (target) {
    if (canAssignCrewToSlot(crewAssignmentMobileSelection.crewId, target)) {
      target.classList.add("crew-assignment-insert-zone-active");
    }
  });
  root.querySelectorAll(".crew-assignment-card").forEach(function (target) {
    if (target !== element) {
      target.classList.add("crew-assignment-swap-target");
    }
  });
}

function clearCrewAssignmentMobileSelection() {
  if (crewAssignmentMobileSelection === null) {
    return;
  }

  var selection = crewAssignmentMobileSelection;
  selection.source.classList.remove("crew-assignment-card-selected");
  selection.root.classList.remove("crew-assignment-selecting");
  selection.root.querySelectorAll(".crew-assignment-insert-zone-active").forEach(function (target) {
    target.classList.remove("crew-assignment-insert-zone-active");
  });
  selection.root.querySelectorAll(".crew-assignment-swap-target").forEach(function (target) {
    target.classList.remove("crew-assignment-swap-target");
  });
  crewAssignmentMobileSelection = null;
}

function assignSelectedCrewToSlot(event, element) {
  var root = element.closest(".crew-assignment-management");
  if (!isCrewAssignmentTouchInput(root) || crewAssignmentMobileSelection === null || crewAssignmentSaving) {
    return;
  }

  event.preventDefault();
  event.stopPropagation();

  var crewId = crewAssignmentMobileSelection.crewId;
  if (!canAssignCrewToSlot(crewId, element)) {
    if (root.dataset.individualTransfer === "1") {
      root.querySelector(".crew-transfer-feedback").textContent =
        getIndividualCrewTransferError(root, getIndividualCrewTransferMoves(root, crewId, element));
    }
    return;
  }

  clearCrewAssignmentMobileSelection();
  saveCrewAssignment(crewId, element.dataset.crewSlot, undefined, element);
}

function clearCrewAssignmentDropTargets(root) {
  root.querySelectorAll(".crew-assignment-drop-active, .crew-assignment-swap-active").forEach(function (target) {
    target.classList.remove("crew-assignment-drop-active", "crew-assignment-swap-active");
  });
}

function cancelCrewAssignmentInteraction() {
  cancelCrewAssignmentPointerDrag();
  clearCrewAssignmentMobileSelection();
  stopCrewAssignmentAutoScroll();
}

function saveCrewAssignment(crewId, slot, swapCrewId, target) {
  var root = document.getElementById("crewAssignmentManagement");
  if (root === null || crewAssignmentSaving) {
    return;
  }

  if (root.dataset.individualTransfer === "1") {
    stageIndividualCrewTransfer(root, crewId, target, swapCrewId);
    return;
  }

  var scrollContainer = root.querySelector(".crew-assignment-management-scroll");
  crewAssignmentScrollTop = scrollContainer.scrollTop;
  crewAssignmentSaving = true;

  var parameters = "B_ASSIGN_CREW_SLOT=1&id=" + encodeURIComponent(root.dataset.spacecraftId)
    + "&crewid=" + encodeURIComponent(crewId)
    + "&slot=" + encodeURIComponent(slot)
    + "&sstr=" + encodeURIComponent(root.dataset.sessionString);
  if (swapCrewId !== undefined) {
    parameters += "&swapcrewid=" + encodeURIComponent(swapCrewId);
  }

  new Ajax.Updater("popupContent", "ship.php", {
    method: "post",
    parameters: parameters,
    evalScripts: true,
    onComplete: function () {
      crewAssignmentSaving = false;
      enablePopupDrag();
    }
  });
}
function showIndividualCrewTransfer(sourceId, sourceType, targetId, targetType) {
  cancelCrewAssignmentInteraction();
  crewAssignmentScrollTop = 0;
  var width = Math.min(1400, Math.max(280, window.innerWidth - 12));
  updatePopup("?SHOW_TRANSFER=1&individual_crew=1&transfer_type=2&is_unload=1&id=" + sourceId
    + "&source_type=" + encodeURIComponent(sourceType) + "&target=" + targetId
    + "&target_type=" + encodeURIComponent(targetType), width, Math.max(0, (window.innerWidth - width) / 2), 16, true, false);
}

function initializeIndividualCrewTransfer() {
  cancelCrewAssignmentInteraction();
  crewAssignmentDraggedCrewId = null;
  crewAssignmentSaving = false;
  initializeCrewAssignmentManagement();
  var root = document.getElementById("crewAssignmentManagement");
  root.querySelectorAll(".crew-assignment-card").forEach(function (card) {
    var zone = card.closest(".crew-assignment-dropzone");
    card.dataset.crewSlot = zone.dataset.crewSlot;
    card.dataset.originalSlot = zone.dataset.crewSlot;
    card.dataset.originalSide = card.closest(".crew-transfer-side").dataset.transferSide;
  });
  root.querySelectorAll(".crew-assignment-dropzone").forEach(function (zone) {
    zone.dataset.initialCount = zone.querySelectorAll(".crew-assignment-card").length;
  });
  refreshIndividualCrewTransfer(root);
}

function getIndividualCrewTransferMoves(root, crewId, target, swapCrewId) {
  var card = root.querySelector('.crew-assignment-card[data-crew-id="' + crewId + '"]');
  if (swapCrewId !== undefined) {
    target = root.querySelector('.crew-assignment-card[data-crew-id="' + swapCrewId + '"]');
  }
  if (!card || !target || !root.contains(target)) {
    return [];
  }
  var zone = target.closest(".crew-assignment-dropzone");
  if (zone === null) {
    return [];
  }
  var moves = [{ card: card, zone: zone }];
  if (swapCrewId !== undefined && target !== card) {
    moves.push({ card: target, zone: card.closest(".crew-assignment-dropzone") });
  }
  return moves;
}

function getIndividualCrewTransferError(root, moves) {
  if (moves.length === 0) {
    return "Bitte wähle einen Crewman und einen Crewposten aus";
  }
  var error = null;
  root.querySelectorAll(".crew-transfer-side").forEach(function (side) {
    var count = Number(side.dataset.fixedCount) + side.querySelectorAll(".crew-assignment-card").length;
    moves.forEach(function (move) {
      count += (side.contains(move.zone) ? 1 : 0) - (side.contains(move.card) ? 1 : 0);
    });
    if (count < Number(side.dataset.minimum)) {
      error = "Die Mindestcrew auf der linken Seite muss erhalten bleiben";
    } else if (count > Number(side.dataset.maximum)) {
      error = "Auf dieser Seite ist kein Crewplatz mehr frei";
    }
  });
  root.querySelectorAll(".crew-assignment-dropzone[data-capacity]").forEach(function (zone) {
    var count = zone.querySelectorAll(".crew-assignment-card").length;
    moves.forEach(function (move) {
      count += (move.zone === zone ? 1 : 0) - (zone.contains(move.card) ? 1 : 0);
    });
    if (count > Math.max(Number(zone.dataset.capacity), Number(zone.dataset.initialCount))) {
      error = "Dieser Crewposten ist bereits vollständig besetzt";
    }
  });
  return error;
}

function stageIndividualCrewTransfer(root, crewId, target, swapCrewId) {
  var moves = getIndividualCrewTransferMoves(root, crewId, target, swapCrewId);
  var error = getIndividualCrewTransferError(root, moves);
  var feedback = root.querySelector(".crew-transfer-feedback");
  if (error !== null) {
    feedback.textContent = error;
    return;
  }
  moves.forEach(function (move) {
    move.zone.insertBefore(move.card, move.zone.querySelector(".crew-assignment-insert-zone"));
    move.card.dataset.crewSlot = move.zone.dataset.crewSlot;
    move.card.classList.toggle("crew-transfer-changed",
      move.card.dataset.originalSide !== move.card.closest(".crew-transfer-side").dataset.transferSide
      || move.card.dataset.originalSlot !== move.zone.dataset.crewSlot);
  });
  clearCrewAssignmentDropTargets(root);
  refreshIndividualCrewTransfer(root);
  feedback.textContent = "";
}

function refreshIndividualCrewTransfer(root) {
  root.querySelectorAll(".crew-assignment-card").forEach(function (card) {
    var side = card.closest(".crew-transfer-side").dataset.transferSide;
    var moved = side !== card.dataset.originalSide;
    var icon = card.querySelector(".crew-transfer-direction");
    card.classList.toggle("crew-transfer-moved", moved);
    if (!moved) {
      if (icon) {
        icon.remove();
      }
      return;
    }
    if (!icon) {
      icon = document.createElement("img");
      icon.className = "crew-transfer-direction";
      icon.draggable = false;
      card.appendChild(icon);
    }
    icon.src = assetUrl("assets/buttons/" + (side === "0" ? "b_from1.png" : "b_to1.png"));
    icon.alt = side === "0" ? "Transfer von rechts nach links" : "Transfer von links nach rechts";
    icon.title = icon.alt;
  });
  root.querySelectorAll(".crew-transfer-side").forEach(function (side) {
    root.querySelector('[data-side-count="' + side.dataset.transferSide + '"]').textContent =
      Number(side.dataset.fixedCount) + side.querySelectorAll(".crew-assignment-card").length;
  });
  root.querySelectorAll(".crew-assignment-dropzone").forEach(function (zone) {
    var count = zone.querySelectorAll(".crew-assignment-card").length;
    var hasCapacity = zone.dataset.capacity !== undefined;
    zone.previousElementSibling.querySelector("span").textContent =
      count + (hasCapacity ? " / " + zone.dataset.capacity : " zugewiesen");
    var empty = zone.querySelector(".crew-assignment-empty");
    if (empty) {
      empty.hidden = count > 0;
    }
    var insert = zone.querySelector(".crew-assignment-insert-zone");
    if (insert) {
      insert.style.display = hasCapacity && count >= Number(zone.dataset.capacity) ? "none" : "";
    }
  });
}

function resetIndividualCrewTransfer() {
  cancelCrewAssignmentInteraction();
  var root = document.getElementById("crewAssignmentManagement");
  root.querySelectorAll(".crew-assignment-card").forEach(function (card) {
    var side = root.querySelector('[data-transfer-side="' + card.dataset.originalSide + '"]');
    var zone = side.querySelector('.crew-assignment-dropzone[data-crew-slot="' + card.dataset.originalSlot + '"]');
    zone.insertBefore(card, zone.querySelector(".crew-assignment-insert-zone"));
    card.dataset.crewSlot = card.dataset.originalSlot;
    card.classList.remove("crew-transfer-changed");
  });
  refreshIndividualCrewTransfer(root);
  root.querySelector(".crew-transfer-feedback").textContent = "";
}

function submitIndividualCrewTransfer(form) {
  if (form.dataset.submitting === "1") {
    return false;
  }
  var placements = [];
  form.querySelectorAll(".crew-assignment-card").forEach(function (card) {
    placements.push({
      id: Number(card.dataset.crewId),
      side: Number(card.closest(".crew-transfer-side").dataset.transferSide),
      slot: Number(card.dataset.crewSlot),
      originalSide: Number(card.dataset.originalSide),
      originalSlot: Number(card.dataset.originalSlot)
    });
  });
  form.elements.crew_placements.value = JSON.stringify(placements);
  form.dataset.submitting = "1";
  return true;
}

function showEpsUsage(element, id) {
  updatePopupAtElement(element, "?SHOW_EPS_USAGE=1&id=" + id);
}
function showCommunication(element, id) {
  updatePopupAtElement(element, "?SHOW_SPACECRAFT_COMMUNICATION=1&id=" + id, function () {
    // Nach dem AJAX-Update initialisieren
    var emergencyTextElement = document.getElementById('emergencytext');
    if (emergencyTextElement) {
      var limit = parseInt(emergencyTextElement.getAttribute('data-limit'));
      if (limit) {
        initEmergencyTextLimiter(limit);
      }
    }
  });
}
function sendBroadcast(form) {
  if (form.dataset.submitting === "1") {
    return false;
  }

  form.dataset.submitting = "1";

  var submitButton = form.querySelector('input[type="submit"]');
  if (submitButton) {
    submitButton.disabled = true;
  }

  new Ajax.Request(form.action, {
    method: "post",
    parameters: getBroadcastParameters(form),
    onSuccess: function (response) {
      var broadcastResponse = getBroadcastResponse(response.responseText);

      if (!broadcastResponse) {
        if (!updateBroadcastInnerContent(response.responseText, form)) {
          showBroadcastFeedback("Broadcast konnte nicht verarbeitet werden");
        }
        return;
      }

      updateBroadcastSessionString(form, broadcastResponse.sessionString);
      showBroadcastFeedback(broadcastResponse.message);
    },
    onFailure: function () {
      showBroadcastFeedback("Broadcast konnte nicht gesendet werden");
    },
    onComplete: function () {
      form.dataset.submitting = "0";

      if (submitButton) {
        submitButton.disabled = false;
      }
    }
  });

  return false;
}

function getBroadcastParameters(form) {
  return [
    "B_SEND_BROADCAST=1",
    "broadcastPopup=1",
    "switch=1",
    "id=" + encodeURIComponent(getBroadcastFormValue(form, "id")),
    "sstr=" + encodeURIComponent(getBroadcastFormValue(form, "sstr")),
    "text=" + encodeURIComponent(getBroadcastFormValue(form, "text"))
  ].join("&");
}

function getBroadcastFormValue(form, name) {
  var element = form.querySelector('[name="' + name + '"]');

  if (!element) {
    return "";
  }

  return element.value;
}

function getBroadcastResponse(responseText) {
  var wrapper = document.createElement("div");
  wrapper.innerHTML = responseText;

  var responseElement = wrapper.querySelector("#broadcast_response");

  if (!responseElement) {
    return null;
  }

  return {
    message: responseElement.getAttribute("data-message") || "",
    sessionString: responseElement.getAttribute("data-sstr") || ""
  };
}

function updateBroadcastSessionString(form, sessionString) {
  if (!sessionString) {
    return;
  }

  var sessionStringElement = form.querySelector('[name="sstr"]');

  if (sessionStringElement) {
    sessionStringElement.value = sessionString;
  }
}

function updateBroadcastInnerContent(responseText, form) {
  var innerContent = $("innerContent");

  if (!innerContent) {
    return false;
  }

  innerContent.update(responseText);
  closeAjaxWindow();
  window.history.pushState(
    null,
    "",
    form.action + "?SHOW_SPACECRAFT=1&id=" + encodeURIComponent(getBroadcastFormValue(form, "id"))
  );

  if (typeof initTooltips === "function") {
    initTooltips();
  }

  return true;
}

function showBroadcastFeedback(message) {
  var result = $("result");

  if (!result) {
    return;
  }

  result.update(
    '<table class="use"><tr><th>Meldung</th></tr><tr><td>'
    + escapeBroadcastMessage(message)
    + '</td></tr></table><br />'
  );
  result.show();
}

function escapeBroadcastMessage(value) {
  return String(value)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}
function startNewSpacecraftLog() {
  resetSpacecraftLogForm("", "B_ADD_SHIP_LOG", "Eintrag erstellen", "Kommentar schreiben", false);

  if ($("showWriteLogButtonContainer")) {
    Element.hide($("showWriteLogButtonContainer"));
  }
  if ($("writelog")) {
    Element.show($("writelog"));
  }
  if ($("spacecraftLogText")) {
    $("spacecraftLogText").focus();
  }
}

function startSpacecraftLogEdit(element, logId) {
  resetSpacecraftLogForm(
    element.getAttribute("data-log-text") || "",
    "B_EDIT_SPACECRAFT_LOG",
    "Eintrag speichern",
    "Logeintrag bearbeiten",
    true,
    logId
  );

  if ($("showWriteLogButtonContainer")) {
    Element.hide($("showWriteLogButtonContainer"));
  }
  if ($("writelog")) {
    Element.show($("writelog"));
  }
  if ($("spacecraftLogText")) {
    $("spacecraftLogText").focus();
  }
}

function cancelSpacecraftLogEdit() {
  resetSpacecraftLogForm("", "B_ADD_SHIP_LOG", "Eintrag erstellen", "Kommentar schreiben", false);

  if ($("writelog")) {
    Element.hide($("writelog"));
  }
  if ($("showWriteLogButtonContainer")) {
    Element.show($("showWriteLogButtonContainer"));
  }
}

function resetSpacecraftLogForm(text, actionName, submitLabel, title, showCancel, logId) {
  if ($("spacecraftLogText")) {
    $("spacecraftLogText").value = text;
  }
  if ($("spacecraftLogId")) {
    $("spacecraftLogId").value = logId || 0;
  }
  if ($("spacecraftLogSubmit")) {
    $("spacecraftLogSubmit").name = actionName;
    $("spacecraftLogSubmit").value = submitLabel;
  }
  if ($("spacecraftLogFormTitle")) {
    $("spacecraftLogFormTitle").update(title);
  }
  if ($("spacecraftLogCancel")) {
    $("spacecraftLogCancel").style.display = showCancel ? "" : "none";
  }

  setSpacecraftLogbookAction(actionName, logId || 1);
}

function setSpacecraftLogbookAction(actionName, actionValue) {
  if ($("spacecraftLogbookAction")) {
    $("spacecraftLogbookAction").value = actionName;
  }
  if ($("spacecraftLogbookActionValue")) {
    $("spacecraftLogbookActionValue").value = actionValue;
  }
}

function submitSpacecraftLogbookForm(form) {
  if (form.dataset.submitting === "1") {
    return false;
  }

  form.dataset.submitting = "1";

  var actionName = $("spacecraftLogbookAction") ? $("spacecraftLogbookAction").value : "B_ADD_SHIP_LOG";
  var actionValue = $("spacecraftLogbookActionValue") ? $("spacecraftLogbookActionValue").value : 1;
  var parameters = Form.serialize(form, { hash: false, submit: false });
  parameters += "&" + encodeURIComponent(actionName) + "=" + encodeURIComponent(actionValue);
  parameters += "&communicationPopup=1";
  parameters += "&SHOW_SPACECRAFT_COMMUNICATION=1";

  new Ajax.Updater("popupContent", form.action, {
    method: "post",
    parameters: parameters,
    evalScripts: true,
    onComplete: function () {
      form.dataset.submitting = "0";
      enablePopupDrag();
      switchMenuToLogbook();

      if (typeof initTooltips === "function") {
        initTooltips();
      }
    }
  });

  return false;
}
function openTradeMenu(element, postid) {
  updatePopupAtElement(element,
    "?SHOW_TRADEMENU=1&id=" + spacecraftid + "&postid=" + postid
  );
}
function openWasteMenu(element) {
  updatePopupAtElement(element,
    "?SHOW_WASTEMENU=1&id=" + spacecraftid
  );
}
function switchTransferFromAccount(postid) {
  ajax_update(
    "trademenutransfer",
    "?SHOW_TRADEMENU_TRANSFER=1&id=" +
    spacecraftid +
    "&mode=from&postid=" +
    postid
  );
  $("transfertoaccount").removeClassName("selected");
  $("transferfromaccount").addClassName("selected");
}
function switchTransferToAccount(postid) {
  ajax_update(
    "trademenutransfer",
    "?SHOW_TRADEMENU_TRANSFER=1&id=" +
    spacecraftid +
    "&mode=to&postid=" +
    postid
  );
  $("transferfromaccount").removeClassName("selected");
  $("transfertoaccount").addClassName("selected");
}
function switchMenuToBroadcast() {
  $("menuemergency").removeClassName("selected");
  $("menulogbook").removeClassName("selected");
  $("menubroadcast").addClassName("selected");

  document.getElementById("broadcast").style.display = "";
  document.getElementById("logbook").style.display = "none";
  document.getElementById("emergency").style.display = "none";
}
function switchMenuToLogbook() {
  $("menubroadcast").removeClassName("selected");
  $("menuemergency").removeClassName("selected");
  $("menulogbook").addClassName("selected");

  document.getElementById("logbook").style.display = "";
  document.getElementById("broadcast").style.display = "none";
  document.getElementById("emergency").style.display = "none";
}
function switchMenuToEmergency() {
  $("menubroadcast").removeClassName("selected");
  $("menulogbook").removeClassName("selected");
  $("menuemergency").addClassName("selected");

  document.getElementById("emergency").style.display = "";
  document.getElementById("broadcast").style.display = "none";
  document.getElementById("logbook").style.display = "none";
}
function switchScanToDetails() {
  $("menuScanLogbook").removeClassName("selected");
  $("menuScanCrew").removeClassName("selected");
  $("menuScanDetails").addClassName("selected");

  document.getElementById("scandetails").style.display = "";
  document.getElementById("scanlogbook").style.display = "none";
  document.getElementById("scancrew").style.display = "none";
}
function switchScanToLogbook() {
  $("menuScanDetails").removeClassName("selected");
  $("menuScanCrew").removeClassName("selected");
  $("menuScanLogbook").addClassName("selected");

  document.getElementById("scanlogbook").style.display = "";
  document.getElementById("scandetails").style.display = "none";
  document.getElementById("scancrew").style.display = "none";
}
function switchScanToCrew() {
  $("menuScanDetails").removeClassName("selected");
  $("menuScanLogbook").removeClassName("selected");
  $("menuScanCrew").addClassName("selected");

  document.getElementById("scancrew").style.display = "";
  document.getElementById("scandetails").style.display = "none";
  document.getElementById("scanlogbook").style.display = "none";
}
function showRegionInfo(element, region) {
  updatePopupAtElement(element,
    "?SHOW_REGION_INFO=1&id=" + spacecraftid + "&regionid=" + region
  );
}
function showColonyScan(element) {
  updatePopupAtElement(element, "?SHOW_COLONY_SCAN=1&id=" + spacecraftid);
}
function awayMissionAction(action, page = 0, field = 0) {
  const mission = document.getElementById('away-mission');
  if (!mission || mission.dataset.busy === 'true') {
    return;
  }
  mission.dataset.busy = 'true';
  new Ajax.Request('ship.php', {
    method: 'post',
    parameters: {
      B_AWAY_MISSION: 1,
      id: mission.dataset.shipId,
      sstr: mission.dataset.sessionString,
      mission_action: action,
      mission_page: page,
      field: field,
      switch: 1
    },
    onSuccess: function (response) {
      const content = new DOMParser().parseFromString(response.responseText, 'text/html');
      if (action === 'reward' && content.querySelector('#shipform')) {
        $('innerContent').update(response.responseText);
        closeAjaxWindow();
        window.history.pushState(null, '', 'ship.php?SHOW_SPACECRAFT=1&id=' + encodeURIComponent(mission.dataset.shipId));
        if (typeof initTooltips === 'function') {
          initTooltips();
        }
        return;
      }
      $('popupContent').update(response.responseText);
      enablePopupDrag();
    },
    onComplete: function () {
      mission.dataset.busy = 'false';
    }
  });
}
function showColonyMessage(element) {
  updatePopupAtElement(element, "?SHOW_COLONY_MESSAGE=1&id=" + spacecraftid, 500);
}
function showRepairOptions(element, spacecraftid) {
  updatePopupAtElement(element, "?id=" + spacecraftid + "&SHOW_REPAIR_OPTIONS=1");
}

function analyseBuoy(element, buoyId) {
  updatePopupAtElement(element, `?SHOW_ANALYSE_BUOY=1&id=${spacecraftid}&buoyid=${buoyId}`);
}
function showWormholeControl(element) {
  updatePopupAtElement(element, 'ship.php?SHOW_WORMHOLE_CONTROL=1&id=' + spacecraftid);
}
function showFightLog(element) {
  updatePopupAtElement(element, null);
  $("popupContent").innerHTML = $("fightlog").innerHTML;
}
function showRenameCrew(obj, crew_id) {
  obj.hide();
  $("rn_crew_" + crew_id + "_input").show();
}
function renameCrew(crew_id) {
  crewName = $("rn_crew_" + crew_id + "_value").value;
  if (crewName.length < 1) {
    $("rn_crew_" + crew_id).show();
    $("rn_crew_" + crew_id + "_input").hide();
    return;
  }
  ajax_update(
    "rn_crew_" + crew_id,
    `?B_RENAME_CREW=1&id=${spacecraftid}&crewid=${crew_id}&`
    + Form.Element.serialize("rn_crew_" + crew_id + "_value")
  );
}
function adjustCellHeight(image) {
  var cell = image.closest("td") || image.parentNode.parentNode;
  var height = image.offsetHeight;

  if (height === 0) {
    return;
  }

  cell.style.height = height + 10 + "px";

  var graphics = cell.querySelectorAll(".indexedGraphics, .indexedGraphicsShips");
  graphics.forEach(function (graphic) {
    graphic.style.top = "50%";
    graphic.style.marginTop = -((graphic.offsetHeight || height) / 2) + "px";
  });
}
function adjustCellWidth(image) {
  var cell = image.closest("td") || image.parentNode.parentNode;
  var width = image.offsetWidth;

  if (width === 0) {
    return;
  }

  var cellWidth = cell.offsetWidth;

  if (width > cellWidth) {
    cell.style.minWidth = width + 5 + "px";
  } else {
    cell.style.minWidth = cellWidth + "px";
  }
}

let reactorOutput = null;
let epsUsage = null;
let flightCost = null;
let missingEps = null;
let currentWarpdrive = null;
let maxWarpdrive = null;

function setReactorSplitConstants(output, usage, cost, meps, wd, mwd) {
  reactorOutput = output;
  epsUsage = usage;
  flightCost = cost;
  missingEps = meps;
  currentWarpdrive = wd;
  maxWarpdrive = mwd;
}

function updateReactorValues() {
  if (reactorOutput === null || epsUsage === null || flightCost === null ||
    missingEps === null || currentWarpdrive === null || maxWarpdrive === null) {
    return;
  }

  // calculate absolute values
  const warpdriveSplit = Number.parseInt(document.getElementById("warpdriveSplit")?.value ?? 0);
  const maxWarpdriveGain = Math.max(
    0,
    Math.floor((reactorOutput - epsUsage) / flightCost)
  );
  const warpDriveProduction = Math.round(
    (1 - warpdriveSplit / 100) * maxWarpdriveGain
  );
  const epsProduction =
    warpdriveSplit === 0
      ? Math.min(reactorOutput, epsUsage)
      : reactorOutput - warpDriveProduction * flightCost;

  // set input labels
  const calculatedEPSEl = document.getElementById("calculatedEPS");
  if (calculatedEPSEl) {
    calculatedEPSEl.textContent =
      epsProduction > 0 ? "+" + epsProduction : String(epsProduction);
  }
  const calculatedWarpDriveEl = document.getElementById("calculatedWarpDrive");
  if (calculatedWarpDriveEl) {
    calculatedWarpDriveEl.textContent =
      warpDriveProduction > 0 ? "+" + warpDriveProduction : "0";
  }

  // calculate effective values
  let epsChange = epsProduction - epsUsage;
  let missingWarpdrive = maxWarpdrive - currentWarpdrive;
  let effEpsProduction = Math.min(missingEps, epsChange);
  let effWarpdriveProduction = Math.min(missingWarpdrive, warpDriveProduction);

  if (document.getElementById("autoCarryOver")?.checked ?? true) {
    let excess = Math.max(
      0,
      reactorOutput -
      epsUsage -
      effEpsProduction -
      effWarpdriveProduction * flightCost
    );
    epsChange = epsProduction + excess - epsUsage;

    effEpsProduction = Math.min(missingEps, epsChange);
    effWarpdriveProduction = Math.min(
      missingWarpdrive,
      warpDriveProduction + (excess == 0 ? 0 : Math.floor(excess / flightCost))
    );
  }

  // set effective labels
  const effectiveEpsEl = document.getElementById("effectiveEps");
  if (effectiveEpsEl) {
    effectiveEpsEl.textContent =
      effEpsProduction > 0 ? "+" + effEpsProduction : String(effEpsProduction);
  }
  const effectiveWarpdriveEl = document.getElementById("effectiveWarpdrive");
  if (effectiveWarpdriveEl) {
    effectiveWarpdriveEl.textContent =
      effWarpdriveProduction > 0
        ? "+" + effWarpdriveProduction
        : String(effWarpdriveProduction);
  }
  const reactorUsageEl = document.getElementById("reactorUsage");
  if (reactorUsageEl) {
    const usage = epsUsage + effEpsProduction + effWarpdriveProduction * flightCost;
    reactorUsageEl.textContent = isNaN(usage) ? "0" : usage;
  }
}

var saveTimeout;

function saveWarpCoreSplit(shipId) {
  clearTimeout(saveTimeout);

  value = document.getElementById("warpdriveSplit").value;
  autoCarryOver = document.getElementById("autoCarryOver").checked ? 1 : 0;
  fleetSplit = document.getElementById("fleetSplit").checked ? 1 : 0;

  params = `B_SPLIT_REACTOR_OUTPUT=1&id=${shipId}&value=${value}&fleet=${fleetSplit}&autocarryover=${autoCarryOver}&sstr=${sstr}`;

  saveTimeout = setTimeout(function () {
    new Ajax.Updater("result", "station.php", {
      method: "post",
      parameters: params,
      evalScripts: true,
      onSuccess: function () {
        $("result").show();
      },
    });
  }, 150);
}

function updateSelectedSpacecraftId(spacecraftid) {
  var selshipid = document.getElementById("selshipid");
  if (selshipid) {
    selshipid.value = spacecraftid;
  }
}

function toggleTransferMessage(type) {
  var messageId = type + "TransferMessage";
  var message = document.getElementById(messageId);
  if (message.style.display === "none") {
    message.style.display = "block";
  } else {
    message.style.display = "none";
  }
}

function showSystemSettingsWindow(element, name) {
  updatePopupAtElement(element, `?SHOW_SYSTEM_SETTINGS_AJAX=1&id=${spacecraftid}&system=${name}`,
    400, "systemSettings"
  );
}
function showLSSFilter(element) {
  updatePopupAtElement(element, '?SHOW_LSS_FILTER=1&id=' + spacecraftid);
}

function selectLssMode(mode) {
  actionToInnerContent(
    "B_SET_LSS_MODE",
    `id=${spacecraftid}&mode=${mode}&sstr=${sstr}`
  );
}

function initEmergencyTextLimiter(limit) {
  var emergencyTextElement = document.getElementById('emergencytext');
  if (emergencyTextElement && !emergencyTextElement.hasAttribute('data-initialized')) {
    emergencyTextElement.setAttribute('data-initialized', 'true');
    emergencyTextElement.addEventListener(
      "keyup",
      function () {
        var length = this.value.length;
        document.getElementById('emergencyTextLength').innerHTML = length;
        if (length > limit) {
          document.getElementById('emergencyTextLength').classList.add('error');
          document.getElementById('startEmergencyButton').disabled = true;
        } else {
          document.getElementById('emergencyTextLength').classList.remove('error');
          document.getElementById('startEmergencyButton').disabled = false;
        }
      },
      false
    );
  }
}

function initCommunicationObserver() {
  var observer = new MutationObserver(function (mutations) {
    mutations.forEach(function (mutation) {
      if (mutation.type === 'childList') {
        var emergencyTextElement = document.getElementById('emergencytext');
        if (emergencyTextElement && !emergencyTextElement.hasAttribute('data-initialized')) {
          var limit = parseInt(emergencyTextElement.getAttribute('data-limit'));
          if (limit) {
            initEmergencyTextLimiter(limit);
          }
        }
      }
    });
  });

  observer.observe(document.body, {
    childList: true,
    subtree: true
  });
}

function updateWarpSignatureCountdown() {
  const currentTime = Math.floor(Date.now() / 1000);
  const remainingSeconds = Math.max(0, warpSignatureEndTime - currentTime);

  if (remainingSeconds <= 0) {
    document.getElementById('warpSignatureCountdown').textContent = "00:00";
    return;
  }

  const minutes = Math.floor(remainingSeconds / 60);
  const seconds = remainingSeconds % 60;

  const formattedMinutes = minutes.toString().padStart(2, '0');
  const formattedSeconds = seconds.toString().padStart(2, '0');

  document.getElementById('warpSignatureCountdown').textContent = `${formattedMinutes}:${formattedSeconds}`;

  setTimeout(updateWarpSignatureCountdown, 1000);
}
function addWormholeRestriction(entryId) {
  // Das ist der Typ aus der Dropdown: 1=USER, 2=ALLIANCE, 3=FACTION
  var typeValue = $('wormhole_type_' + entryId).value;
  // Das ist das Ziel aus dem entsprechenden Input-Feld
  var targetValue = $('whtarget_' + typeValue + '_' + entryId).value;
  // Mode: 1=ALLOW, 2=DENY
  var modeValue = $('whmode_' + entryId).value;
  var sessionString = $('wormhole_sstr').value;

  ajax_update(
    'wormhole_restrictions_' + entryId,
    'ship.php?B_ADD_WORMHOLE_RESTRICTION=1&id=' + spacecraftid +
    "&entryId=" + entryId +
    "&type=" + typeValue +
    "&target=" + targetValue +
    "&mode=" + modeValue +
    "&sstr=" + sessionString
  );
}

function deleteWormholeRestriction(restrictionId, entryId, sstr) {
  if (!sstr) {
    sstr = $('wormhole_sstr').value;
  }

  ajax_update(
    'wormhole_restrictions_' + entryId,
    'ship.php?B_DELETE_WORMHOLE_RESTRICTION=1&id=' + spacecraftid +
    "&restrictionId=" + restrictionId +
    "&entryId=" + entryId +
    "&sstr=" + sstr
  );
}

document.addEventListener('DOMContentLoaded', function () {
  initCommunicationObserver();

  if (document.getElementById('warpSignatureCountdown')) {
    updateWarpSignatureCountdown();
  }
});

function initializeCrewSkillRadar() {
  const charts = document.querySelectorAll('[data-crew-skill-radar]:not([data-initialized])');

  charts.forEach(function (chart) {
    let data;
    try {
      data = JSON.parse(chart.dataset.radarData);
    } catch (error) {
      return;
    }

    if (!Array.isArray(data.skills) || data.skills.length !== 6 || !Array.isArray(data.ranks) || data.ranks.length < 2) {
      return;
    }

    const ranks = data.ranks.slice().sort(function (left, right) {
      return Number(left.expertise) - Number(right.expertise);
    });
    const svgNamespace = 'http://www.w3.org/2000/svg';
    const size = 420;
    const center = size / 2;
    const radius = 132;
    const getPoint = function (distance, index) {
      const angle = -Math.PI / 2 + index * (2 * Math.PI / data.skills.length);
      return {
        x: center + Math.cos(angle) * distance,
        y: center + Math.sin(angle) * distance
      };
    };
    const createElement = function (name) {
      return document.createElementNS(svgNamespace, name);
    };
    const getPoints = function (distance) {
      return data.skills.map(function (skill, index) {
        const point = getPoint(distance, index);
        return point.x.toFixed(2) + ',' + point.y.toFixed(2);
      }).join(' ');
    };
    const getProgress = function (expertise) {
      const value = Math.max(0, Number(expertise) || 0);
      const maxIndex = ranks.length - 1;

      if (value >= Number(ranks[maxIndex].expertise)) {
        return 1;
      }

      for (let index = 1; index <= maxIndex; index++) {
        const previous = Number(ranks[index - 1].expertise);
        const current = Number(ranks[index].expertise);
        if (value <= current) {
          const intervalProgress = current === previous ? 0 : (value - previous) / (current - previous);
          return ((index - 1) + intervalProgress) / maxIndex;
        }
      }

      return 0;
    };
    const getRankName = function (expertise) {
      let rank = ranks[0];
      const value = Number(expertise) || 0;

      ranks.forEach(function (currentRank) {
        if (value >= Number(currentRank.expertise)) {
          rank = currentRank;
        }
      });

      return rank.name;
    };
    const svg = createElement('svg');
    svg.setAttribute('class', 'crew-skill-radar-svg');
    svg.setAttribute('viewBox', '0 0 ' + size + ' ' + size);
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', 'Fähigkeitsprofil der Positionsexpertisen');

    const title = createElement('title');
    title.textContent = data.skills.map(function (skill) {
      return skill.name + ': ' + skill.expertise + ' XP (' + getRankName(skill.expertise) + ')';
    }).join(', ');
    svg.appendChild(title);

    for (let index = 1; index < ranks.length; index++) {
      const grid = createElement('polygon');
      grid.setAttribute('class', 'crew-skill-radar-grid' + (index === ranks.length - 1 ? ' crew-skill-radar-grid-outer' : ''));
      grid.setAttribute('points', getPoints(radius * index / (ranks.length - 1)));
      svg.appendChild(grid);
    }

    data.skills.forEach(function (skill, index) {
      const axisEnd = getPoint(radius, index);
      const axis = createElement('line');
      axis.setAttribute('class', 'crew-skill-radar-axis');
      axis.setAttribute('x1', center);
      axis.setAttribute('y1', center);
      axis.setAttribute('x2', axisEnd.x);
      axis.setAttribute('y2', axisEnd.y);
      svg.appendChild(axis);
    });

    const skillPoints = data.skills.map(function (skill, index) {
      return getPoint(radius * getProgress(skill.expertise), index);
    });
    const activeSkillPoints = skillPoints.reduce(function (points, point, index) {
      if (Number(data.skills[index].expertise) > 0) {
        points.push({
          index: index,
          point: point
        });
      }
      return points;
    }, []);
    const getBaseRadius = function (point) {
      return Math.min(Math.hypot(point.x - center, point.y - center) * 0.6, radius * 0.36);
    };
    let radarPoints = activeSkillPoints.map(function (skillPoint) {
      return skillPoint.point;
    });

    if (activeSkillPoints.length === 1) {
      const skillPoint = activeSkillPoints[0];
      const baseRadius = getBaseRadius(skillPoint.point);
      radarPoints = [
        getPoint(baseRadius, skillPoint.index - 0.5),
        skillPoint.point,
        getPoint(baseRadius, skillPoint.index + 0.5)
      ];
    } else if (activeSkillPoints.length === 2) {
      const baseRadius = Math.min(getBaseRadius(activeSkillPoints[0].point), getBaseRadius(activeSkillPoints[1].point));
      radarPoints.push(getPoint(baseRadius, (activeSkillPoints[0].index + activeSkillPoints[1].index) / 2));
    }

    if (radarPoints.length >= 3) {
      const skillPolygon = createElement('polygon');
      skillPolygon.setAttribute('class', 'crew-skill-radar-value');
      skillPolygon.setAttribute('points', radarPoints.map(function (point) {
        return point.x.toFixed(2) + ',' + point.y.toFixed(2);
      }).join(' '));
      svg.appendChild(skillPolygon);
    }

    activeSkillPoints.forEach(function (skillPoint) {
      const point = skillPoint.point;
      const marker = createElement('circle');
      marker.setAttribute('class', 'crew-skill-radar-marker');
      marker.setAttribute('cx', point.x);
      marker.setAttribute('cy', point.y);
      marker.setAttribute('r', 3);
      svg.appendChild(marker);
    });

    data.skills.forEach(function (skill, index) {
      const labelPoint = getPoint(radius + 35, index);
      const text = createElement('text');
      const words = String(skill.name).split(' ');
      const lines = words.length > 1
        ? [words.slice(0, Math.ceil(words.length / 2)).join(' '), words.slice(Math.ceil(words.length / 2)).join(' ')]
        : words;

      text.setAttribute('class', 'crew-skill-radar-label');
      text.setAttribute('x', labelPoint.x);
      text.setAttribute('y', labelPoint.y - (lines.length - 1) * 6);
      text.setAttribute('text-anchor', labelPoint.x < center - 10 ? 'end' : (labelPoint.x > center + 10 ? 'start' : 'middle'));

      lines.forEach(function (line, lineIndex) {
        const span = createElement('tspan');
        span.setAttribute('x', labelPoint.x);
        span.setAttribute('dy', lineIndex === 0 ? 0 : 13);
        span.textContent = line;
        text.appendChild(span);
      });

      svg.appendChild(text);
    });

    chart.replaceChildren(svg);
    chart.dataset.initialized = '1';
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeCrewSkillRadar);
} else {
  initializeCrewSkillRadar();
}

(function () {
  function updateAssimilation() {
    document.querySelectorAll('[data-assimilation-active="1"]').forEach(function (element) {
      var data = element.dataset;
      if (!data.assimilationClientEpoch) {
        data.assimilationClientEpoch = String(Date.now());
      }
      var now = Number(data.assimilationNow) + (Date.now() - Number(data.assimilationClientEpoch)) / 1000;
      var duration = Math.max(60, Number(data.assimilationDuration));
      var initial = Number(data.assimilationInitial);
      var elapsed = Math.floor(Math.max(0, now - Number(data.assimilationStart)));
      var progress = Math.min(10000, Math.max(Number(data.assimilationProgress) * 100, initial + Math.floor(elapsed * (10000 - initial) / duration))) / 100;
      if (!Number.isFinite(progress)) return;
      data.assimilationProgress = String(progress);
      var overlay = element.querySelector('.borg-assimilation-overlay');
      if (overlay) {
        overlay.style.clipPath = 'inset(0 0 0 ' + (100 - progress) + '%)';
        if (progress >= 100) element.querySelector('img').style.visibility = 'hidden';
      }
      var value = element.querySelector('[data-assimilation-value]');
      if (value) value.textContent = progress.toFixed(1).replace('.', ',') + '%';
      var remaining = element.querySelector('[data-assimilation-remaining]');
      if (remaining) {
        var seconds = Math.max(0, Math.ceil(Number(data.assimilationStart) + duration - now));
        var label = element.querySelector('[data-assimilation-countdown-label]');
        if (label) label.textContent = seconds > 0 ? 'Verbleibende Zeit: ' : '';
        remaining.textContent = seconds > 0 ? Math.floor(seconds / 60) + 'm ' + (seconds % 60) + 's' : 'Abschluss wird verarbeitet';
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', updateAssimilation);
  } else {
    updateAssimilation();
  }
  window.setInterval(updateAssimilation, 1000);
}());
