window.assetUrl ??= (url) => url;
(function () {
	"use strict";

	const VIEW_PADDING_CELLS = 3;
	const MIN_SCALE = 0.08;
	const MAX_SCALE = 8;
	const AXIS_TOP_HEIGHT = 24;
	const AXIS_LEFT_WIDTH = 42;
	const AXIS_MIN_LABEL_SPACING = 26;
	const AXIS_MIN_TICK_SPACING = 6;
	const TOOLTIP_ITEM_LIMIT = 8;
	const CONTACT_ANIMATION_MS = 300;
	const ALLIANCE_CONTACT_COLOR = "#67e878";
	const OWN_CONTACT_COLOR = "#ffffff";
	const FOREIGN_CONTACT_COLOR = "#ffe06b";
	const ENEMY_CONTACT_COLOR = "#ff4a4a";
	const EFFECT_NO_SPACECRAFT_COUNT = "NO_SPACECRAFT_COUNT";
	const EFFECT_DUBIOUS_SPACECRAFT_COUNT = "DUBIOUS_SPACECRAFT_COUNT";

	function clamp(value, min, max) {
		return Math.max(min, Math.min(max, value));
	}

	function fieldKey(x, y) {
		return x + ":" + y;
	}

	function escapeHtml(value) {
		return String(value)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#039;");
	}

	function getCssColor(name, fallback) {
		const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
		return value || fallback;
	}

	function getMapViewportWidth(state) {
		return Math.max(1, state.canvasWidth - AXIS_LEFT_WIDTH);
	}

	function getMapViewportHeight(state) {
		return Math.max(1, state.canvasHeight - AXIS_TOP_HEIGHT);
	}

	function getCanvasPoint(state, clientX, clientY) {
		const rect = state.canvas.getBoundingClientRect();
		return {
			x: clientX - rect.left,
			y: clientY - rect.top
		};
	}

	function initUserStarmap() {
		const root = document.getElementById("userStarmap");
		if (!root || document.readyState === "loading") {
			return;
		}
		if (root.dataset.userStarmapInitialized === "1") {
			return;
		}
		root.dataset.userStarmapInitialized = "1";

		const canvas = document.getElementById("userStarmapCanvas");
		const lifetime = new AbortController();
		const state = {
			root,
			signal: lifetime.signal,
			canvas,
			ctx: canvas.getContext("2d"),
			loading: document.getElementById("userStarmapLoading"),
			tooltip: document.getElementById("userStarmapTooltip"),
			status: document.getElementById("userStarmapStatus"),
			fieldDetails: document.getElementById("userStarmapFieldDetails"),
			imageUrl: root.dataset.imageUrl,
			dataUrl: root.dataset.dataUrl,
			realtimeUrl: root.dataset.realtimeUrl,
			scanUrl: root.dataset.scanUrl,
			sessionString: root.dataset.sessionString,
			layerId: Number(root.dataset.layerId),
			layerWidth: Number(root.dataset.layerWidth),
			layerHeight: Number(root.dataset.layerHeight),
			cellSize: Number(root.dataset.cellSize),
			fieldsPerSection: Number(root.dataset.fieldsPerSection),
			canvasWidth: 1,
			canvasHeight: 1,
			mapPixelWidth: 1,
			mapPixelHeight: 1,
			mapImage: new Image(),
			mapLoaded: false,
			background: null,
			loadId: 0,
			dataLoaded: false,
			drawQueued: false,
			viewInitialized: false,
			scale: 1,
			viewX: 0,
			viewY: 0,
			dragging: false,
			dragMoved: false,
			dragStartX: 0,
			dragStartY: 0,
			dragViewX: 0,
			dragViewY: 0,
			mouseX: 0,
			mouseY: 0,
			lastTouchAt: 0,
			pinching: false,
			pinchStartDistance: 0,
			pinchStartScale: 1,
			pinchWorldX: 0,
			pinchWorldY: 0,
			showTerritory: true,
			showImpassable: false,
			showEffects: false,
			showGrid: true,
			showOwnShips: false,
			showOwnStations: false,
			showAllianceShips: false,
			showAllianceStations: false,
			showSensorContacts: false,
			showSensorCoverage: false,
			selectedSectorId: 0,
			fields: [],
			fieldByKey: new Map(),
			territoryFields: [],
			effectFields: [],
			impassableFields: [],
			iconFields: [],
			spacecrafts: [],
			spacecraftById: new Map(),
			spacecraftByField: new Map(),
			sensorSpacecrafts: [],
			sensorSpacecraftById: new Map(),
			sensorSpacecraftByField: new Map(),
			realtimeStaticSpacecraftIds: new Set(),
			sensorCoverageRuns: [],
			sensorCoverageKeys: new Set(),
			sensorSources: new Map(),
			scanEnergyCost: 15,
			scanSnapshots: new Map(),
			identifiedEnemyIds: new Set(),
			connectionId: "",
			scanSourceByField: new Map(),
			scanPending: false,
			scanMessage: "",
			scanMessageKey: null,
			contactAnimations: new Map(),
			contactAnimationFrame: 0,
			visibleRuns: [],
			iconCache: new Map(),
			selectedField: null,
			realtimeSocket: null,
			realtimeReconnectTimer: 0,
			realtimeTokenTimer: 0,
			realtimeCoverageRefreshTimer: 0,
			realtimeConnecting: false,
			realtimeBackoff: 1500,
			loadingLabel: "Lade Karte",
			loadingProgress: 0,
			loadingDots: 1,
			loadingTimer: 0,
			colors: {
				grid: "rgba(255, 255, 255, 0.16)",
				effects: getCssColor("--color-35", "#d8b34a"),
				impassable: getCssColor("--color-25", "#ff4040"),
				sectorHighlight: getCssColor("--color-35", "#d8b34a"),
				selection: getCssColor("--color-56", "#ffffff"),
				axisBackground: getCssColor("--color-29", "#101010"),
				axisBorder: getCssColor("--color-53", "#333333"),
				axisTick: getCssColor("--color-16", "#555555"),
				axisText: getCssColor("--color-56", "#ffffff"),
				sensorCoverage: getCssColor("--color-35", "#55d7ff")
			}
		};

		wireControls(state);
		resizeCanvas(state);
		loadData(state);

		const observer = new MutationObserver(function () {
			if (root.isConnected) return;
			observer.disconnect();
			state.loadId++;
			lifetime.abort();
			stopLoading(state);
			disableRealtimeContacts(state);
		});
		observer.observe(root.closest("#innerContent") || root.parentNode, { childList: true });

		const resize = () => {
			resizeCanvas(state);
			if (state.viewInitialized) {
				clampView(state);
			}
			scheduleDraw(state);
		};
		window.addEventListener("resize", resize, { signal: state.signal });
		document.addEventListener("fullscreenchange", resize, { signal: state.signal });
	}

	function wireControls(state) {
		document.getElementById("userStarmapLayer").addEventListener("change", function () {
			window.location.href = "starmap.php?layerid=" + this.value;
		});

		document.getElementById("userStarmapRefresh").addEventListener("click", function () {
			loadData(state);
		});

		document.getElementById("userStarmapFit").addEventListener("click", function () {
			const projection = state.background?.element.projection;
			if (projection) return projection.fit();
			fitToVisibleBounds(state);
			scheduleDraw(state);
		});
		document.getElementById("userStarmapZoomIn").addEventListener("click", function () {
			zoomAtViewportCenter(state, 1.25);
		});
		document.getElementById("userStarmapZoomOut").addEventListener("click", function () {
			zoomAtViewportCenter(state, 1 / 1.25);
		});

		wireCheckbox(state, "userStarmapShowTerritory", "showTerritory");
		wireCheckbox(state, "userStarmapShowImpassable", "showImpassable");
		wireCheckbox(state, "userStarmapShowEffects", "showEffects");
		wireCheckbox(state, "userStarmapShowGrid", "showGrid");
		wireCheckbox(state, "userStarmapShowOwnShips", "showOwnShips", true);
		wireCheckbox(state, "userStarmapShowOwnStations", "showOwnStations", true);
		wireCheckbox(state, "userStarmapShowAllianceShips", "showAllianceShips", true);
		wireCheckbox(state, "userStarmapShowAllianceStations", "showAllianceStations", true);
		wireSensorContacts(state);
		wireCheckbox(state, "userStarmapShowSensorCoverage", "showSensorCoverage", true);
		wireSectorSelect(state);

		state.canvas.addEventListener("mousedown", function (event) {
			if (event.button !== 0 || state.background?.element.projection) {
				return;
			}

			if (Date.now() - state.lastTouchAt < 700) {
				return;
			}

			beginDrag(state, event.clientX, event.clientY);
		});

		window.addEventListener("mousemove", function (event) {
			const point = getCanvasPoint(state, event.clientX, event.clientY);
			state.mouseX = point.x;
			state.mouseY = point.y;

			if (state.dragging) {
				updateDrag(state, event.clientX, event.clientY);
				return;
			}

			if (state.background && event.target !== state.canvas) {
				hideTooltip(state);
				return;
			}
			updateTooltip(state);
		}, { signal: state.signal });

		window.addEventListener("mouseup", function (event) {
			if (!state.dragging) {
				return;
			}

			finishDrag(state, event.clientX, event.clientY);
		}, { signal: state.signal });

		state.canvas.addEventListener("mouseleave", function () {
			if (!state.dragging) {
				hideTooltip(state);
			}
		});

		state.canvas.addEventListener("wheel", function (event) {
			event.preventDefault();
			const point = getCanvasPoint(state, event.clientX, event.clientY);
			const projection = state.background?.element.projection;
			if (projection) return projection.wheel(event, point.x, point.y);
			const zoomFactor = event.deltaY < 0 ? 1.15 : 1 / 1.15;
			zoomAtScreenPoint(state, point.x, point.y, zoomFactor);
		}, { passive: false });

		state.canvas.addEventListener("touchstart", function (event) {
			if (state.background?.element.projection) return;
			state.lastTouchAt = Date.now();
			if (event.touches.length === 1) {
				event.preventDefault();
				state.pinching = false;
				beginDrag(state, event.touches[0].clientX, event.touches[0].clientY);
				return;
			}

			if (event.touches.length === 2) {
				event.preventDefault();
				beginPinch(state, event.touches[0], event.touches[1]);
			}
		}, { passive: false });

		state.canvas.addEventListener("touchmove", function (event) {
			if (state.background?.element.projection) return;
			state.lastTouchAt = Date.now();
			if (event.touches.length === 1 && state.dragging) {
				event.preventDefault();
				updateDrag(state, event.touches[0].clientX, event.touches[0].clientY);
				return;
			}

			if (event.touches.length === 2 && state.pinching) {
				event.preventDefault();
				updatePinch(state, event.touches[0], event.touches[1]);
			}
		}, { passive: false });

		state.canvas.addEventListener("touchend", function (event) {
			if (state.background?.element.projection) return;
			state.lastTouchAt = Date.now();
			event.preventDefault();

			if (state.pinching) {
				state.pinching = false;
				if (event.touches.length === 1) {
					beginDrag(state, event.touches[0].clientX, event.touches[0].clientY);
					state.dragMoved = true;
					return;
				}
				state.canvas.classList.remove("isDragging");
				return;
			}

			if (state.dragging && event.changedTouches.length > 0) {
				finishDrag(state, event.changedTouches[0].clientX, event.changedTouches[0].clientY);
			}
		}, { passive: false });

		state.canvas.addEventListener("touchcancel", function (event) {
			state.lastTouchAt = Date.now();
			event.preventDefault();
			state.dragging = false;
			state.pinching = false;
			state.canvas.classList.remove("isDragging");
			hideTooltip(state);
		}, { passive: false });
	}

	function wireCheckbox(state, id, property, syncRealtime) {
		const input = document.getElementById(id);
		state[property] = input.checked;
		input.addEventListener("change", function () {
			state[property] = this.checked;
			if (syncRealtime) {
				syncRealtimeConnection(state);
			}
			updateTooltip(state);
			updateFieldDetails(state, state.selectedField);
			scheduleDraw(state);
		});
	}

	function wireSensorContacts(state) {
		const input = document.getElementById("userStarmapShowSensorContacts");
		if (!input) {
			return;
		}

		state.showSensorContacts = input.checked;
		input.addEventListener("change", function () {
			state.showSensorContacts = this.checked;
			if (!state.showSensorContacts) {
				applySensorSpacecrafts(state, []);
				state.identifiedEnemyIds.clear();
				if (state.realtimeSocket && state.realtimeSocket.readyState === 1) {
					state.realtimeSocket.send(JSON.stringify({ type: "resetTracking" }));
				}
			}
			if (state.showSensorContacts && state.realtimeSocket && !state.realtimeConnecting) {
				enableRealtimeContacts(state);
			} else {
				syncRealtimeConnection(state);
			}
			updateTooltip(state);
			updateFieldDetails(state, state.selectedField);
			scheduleDraw(state);
		});
	}

	function wireSectorSelect(state) {
		const select = document.getElementById("userStarmapSectorHighlight");
		if (!select) {
			return;
		}

		state.selectedSectorId = Number(select.value) || 0;
		select.addEventListener("change", function () {
			state.selectedSectorId = Number(this.value) || 0;
			scheduleDraw(state);
		});
	}

	function resizeCanvas(state) {
		const stage = state.canvas.parentElement;
		const dpr = window.devicePixelRatio || 1;
		state.canvasWidth = Math.max(1, stage.clientWidth);
		state.canvasHeight = Math.max(1, stage.clientHeight);
		state.canvas.width = Math.floor(state.canvasWidth * dpr);
		state.canvas.height = Math.floor(state.canvasHeight * dpr);
		state.canvas.style.width = state.canvasWidth + "px";
		state.canvas.style.height = state.canvasHeight + "px";
		state.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
	}

	function loadData(state) {
		const loadId = ++state.loadId;
		setStatus(state, "Lade Kartendaten...");
		startLoading(state, "Lade Kartendaten", 5);

		fetch(state.dataUrl + "&ts=" + Date.now(), { cache: "no-store", signal: state.signal })
			.then(function (response) {
				if (loadId !== state.loadId) return;
				if (!response.ok) {
					throw new Error("Daten konnten nicht geladen werden");
				}
				setLoadingProgress(state, 20);
				return response.json();
			})
			.then(function (data) {
				if (loadId !== state.loadId || !state.root.isConnected) return;
				setLoadingProgress(state, 35);
				applyData(state, data);
				loadBackground(state, data, loadId);
			})
			.catch(function () {
				if (loadId !== state.loadId) return;
				setStatus(state, "Fehler beim Laden");
				stopLoading(state);
			});
	}

	function applyData(state, data) {
		state.layerWidth = Number(data.layer.width);
		state.layerHeight = Number(data.layer.height);
		state.cellSize = Number(data.cellSize);
		state.fieldsPerSection = Number(data.fieldsPerSection || state.fieldsPerSection);
		state.mapPixelWidth = state.layerWidth * state.cellSize;
		state.mapPixelHeight = state.layerHeight * state.cellSize;
		state.visibleRuns = Array.isArray(data.visibleRuns) ? data.visibleRuns : [];
		state.fields = Array.isArray(data.fields) ? data.fields : [];
		state.fieldByKey = new Map();
		state.territoryFields = [];
		state.effectFields = [];
		state.impassableFields = [];
		state.iconFields = [];
		state.spacecrafts = Array.isArray(data.spacecrafts) ? data.spacecrafts.map(normalizeSpacecraft) : [];
		state.spacecraftById = new Map();
		state.spacecraftByField = new Map();
		clearContactAnimations(state);

		state.fields.forEach(function (field) {
			field.x = Number(field.x);
			field.y = Number(field.y);
			field.effects = Array.isArray(field.effects) ? field.effects : [];
			field.territoryOwnerHtml = field.territoryOwnerHtml || null;
			field.territoryOwnerText = field.territoryOwnerText || null;
			state.fieldByKey.set(fieldKey(field.x, field.y), field);

			if (field.hasTerritory && field.territoryColor) {
				state.territoryFields.push(field);
			}
			if (field.hasEffects) {
				state.effectFields.push(field);
			}
			if (field.isImpassable) {
				state.impassableFields.push(field);
			}
			if (field.icon) {
				state.iconFields.push(field);
				ensureIcon(state, field.icon);
			}
		});

		state.spacecrafts.forEach(function (spacecraft) {
			addStaticSpacecraft(state, spacecraft);
		});

		state.dataLoaded = true;
		state.selectedField = null;
		updateFieldDetails(state, null);
	}

	function normalizeSpacecraft(spacecraft) {
		const isOwn = Boolean(spacecraft.isOwn);
		const isFriendly = Boolean(spacecraft.isFriendly) || isOwn;
		const isEnemy = Boolean(spacecraft.isEnemy) && !isFriendly;
		const hasDetails = spacecraft.hasDetails == null ? (isOwn || isFriendly) : Boolean(spacecraft.hasDetails);

		return {
			id: Number(spacecraft.id),
			name: spacecraft.name || "",
			nameText: spacecraft.nameText || spacecraft.name || "",
			nameHtml: spacecraft.nameHtml || escapeHtml(spacecraft.name || ""),
			type: spacecraft.type || "",
			userId: Number(spacecraft.userId),
			userName: spacecraft.userName || "",
			userNameText: spacecraft.userNameText || spacecraft.userName || "",
			userNameHtml: spacecraft.userNameHtml || escapeHtml(spacecraft.userName || ""),
			allianceId: spacecraft.allianceId == null ? null : Number(spacecraft.allianceId),
			allianceName: spacecraft.allianceName || null,
			allianceNameText: spacecraft.allianceNameText || spacecraft.allianceName || null,
			allianceNameHtml: spacecraft.allianceNameHtml || null,
			rumpId: Number(spacecraft.rumpId),
			rumpName: spacecraft.rumpName || "",
			rumpImage: assetUrl(spacecraft.rumpImage || ""),
			x: Number(spacecraft.x),
			y: Number(spacecraft.y),
			inSystem: Boolean(spacecraft.inSystem),
			systemName: spacecraft.systemName || null,
			isCloaked: Boolean(spacecraft.isCloaked),
			isOwn,
			isFriendly,
			isEnemy,
			hasDetails,
			isSensorContact: Boolean(spacecraft.isSensorContact),
			isCloakedSignature: Boolean(spacecraft.isCloakedSignature),
			isUnscannedSignature: Boolean(spacecraft.isUnscannedSignature),
			hull: Number(spacecraft.hull) || 0,
			maxHull: Number(spacecraft.maxHull) || 0,
			shield: Number(spacecraft.shield) || 0,
			maxShield: Number(spacecraft.maxShield) || 0,
			eps: Number(spacecraft.eps) || 0,
			maxEps: Number(spacecraft.maxEps) || 0,
			warpdrive: Number(spacecraft.warpdrive) || 0,
			maxWarpdrive: Number(spacecraft.maxWarpdrive) || 0,
			alertState: Number(spacecraft.alertState) || 1,
			alertStateName: spacecraft.alertStateName || "Unbekannt"
		};
	}

	function addStaticSpacecraft(state, spacecraft) {
		if (!Number.isFinite(spacecraft.id)) {
			return;
		}

		const key = fieldKey(spacecraft.x, spacecraft.y);
		if (!state.fieldByKey.has(key)) {
			return;
		}

		state.spacecraftById.set(spacecraft.id, spacecraft);

		let entry = state.spacecraftByField.get(key);
		if (!entry) {
			entry = {
				x: spacecraft.x,
				y: spacecraft.y,
				spacecrafts: []
			};
			state.spacecraftByField.set(key, entry);
		}

		entry.spacecrafts.push(spacecraft);
	}

	function removeStaticSpacecraft(state, spacecraftId) {
		const oldSpacecraft = state.spacecraftById.get(spacecraftId);
		if (!oldSpacecraft) {
			return null;
		}

		state.spacecraftById.delete(spacecraftId);
		const key = fieldKey(oldSpacecraft.x, oldSpacecraft.y);
		const entry = state.spacecraftByField.get(key);
		if (!entry) {
			return oldSpacecraft;
		}

		entry.spacecrafts = entry.spacecrafts.filter(function (spacecraft) {
			return spacecraft.id !== spacecraftId;
		});
		if (entry.spacecrafts.length === 0) {
			state.spacecraftByField.delete(key);
		}

		return oldSpacecraft;
	}

	function updateStaticSpacecraft(state, spacecraft, staticVisible) {
		const oldSpacecraft = removeStaticSpacecraft(state, spacecraft.id);
		if (!staticVisible) {
			return;
		}

		const normalized = normalizeSpacecraft(Object.assign({}, oldSpacecraft || {}, spacecraft));
		addStaticSpacecraft(state, normalized);
	}

	function shouldKeepRealtimeConnection(state) {
		if (state.signal?.aborted) return false;
		return state.showSensorContacts
			|| state.showSensorCoverage
			|| state.showOwnShips
			|| state.showOwnStations
			|| state.showAllianceShips
			|| state.showAllianceStations;
	}

	function syncRealtimeConnection(state) {
		if (shouldKeepRealtimeConnection(state)) {
			if (!state.realtimeSocket && !state.realtimeConnecting) {
				enableRealtimeContacts(state);
			}
			return;
		}

		disableRealtimeContacts(state);
	}

	function enableRealtimeContacts(state) {
		if (!state.realtimeUrl || state.realtimeConnecting) {
			return;
		}

		clearRealtimeTimers(state);
		state.realtimeConnecting = true;
		setStatus(state, "Livekontakte werden geladen...");

		fetch(state.realtimeUrl + "&ts=" + Date.now(), { cache: "no-store", signal: state.signal })
			.then(function (response) {
				if (!response.ok) {
					throw new Error("Livekontakte konnten nicht geladen werden");
				}
				return response.json();
			})
			.then(function (data) {
				state.realtimeConnecting = false;
				if (!shouldKeepRealtimeConnection(state)) {
					return;
				}

				applySensorCoverage(state, Array.isArray(data.sensorCoverageRuns) ? data.sensorCoverageRuns : []);
				applySensorSources(state, Array.isArray(data.sensorSources) ? data.sensorSources : []);
				state.scanEnergyCost = Number(data.scanEnergyCost) || 15;
				const spacecrafts = Array.isArray(data.spacecrafts) ? data.spacecrafts : [];
				applyRealtimeStaticSpacecrafts(state, spacecrafts);
				applySensorSpacecrafts(state, state.showSensorContacts ? withDubiousFields(spacecrafts, data.dubiousFields) : []);
				updateFieldDetails(state, state.selectedField);
				scheduleDraw(state);
				if (state.realtimeSocket && state.realtimeSocket.readyState === 1) {
					state.realtimeSocket.send(JSON.stringify({ type: "refresh", token: data.token }));
				} else {
					connectRealtimeSocket(state, data);
				}
				scheduleRealtimeTokenRefresh(state, Number(data.refreshAfter) || 240);
			})
			.catch(function () {
				state.realtimeConnecting = false;
				setStatus(state, "Livekontakte nicht erreichbar");
				if (shouldKeepRealtimeConnection(state)) {
					scheduleRealtimeReconnect(state);
				}
			});
	}

	function disableRealtimeContacts(state) {
		state.realtimeConnecting = false;
		clearRealtimeTimers(state);
		closeRealtimeSocket(state);
		applySensorSpacecrafts(state, []);
		removeRealtimeStaticSpacecrafts(state);
		applySensorCoverage(state, []);
		state.sensorSources.clear();
		state.identifiedEnemyIds.clear();
		clearContactAnimations(state);
		setStatus(state, "Livekontakte aus");
	}

	function applySensorCoverage(state, runs) {
		state.sensorCoverageRuns = normalizeCoverageRuns(runs);
		state.sensorCoverageKeys = buildCoverageKeys(state.sensorCoverageRuns);
	}

	function applySensorSources(state, sources) {
		state.sensorSources = new Map(sources.map(function (source) {
			return [Number(source.id), {
				id: Number(source.id),
				name: source.name || "Sensorquelle",
				eps: Number(source.eps) || 0,
				keys: buildCoverageKeys(normalizeCoverageRuns(Array.isArray(source.runs) ? source.runs : []))
			}];
		}));
	}

	function normalizeCoverageRuns(runs) {
		return runs.map(function (run) {
			return {
				y: Number(run.y),
				startX: Number(run.startX),
				endX: Number(run.endX)
			};
		}).filter(function (run) {
			return Number.isFinite(run.y)
				&& Number.isFinite(run.startX)
				&& Number.isFinite(run.endX)
				&& run.startX <= run.endX;
		});
	}

	function buildCoverageKeys(runs) {
		const keys = new Set();
		runs.forEach(function (run) {
			for (let x = run.startX; x <= run.endX; x++) {
				keys.add(fieldKey(x, run.y));
			}
		});

		return keys;
	}

	function withDubiousFields(spacecrafts, fields) {
		return [...(spacecrafts || []), ...(fields || []).map(point => ({
			id: Number.MIN_SAFE_INTEGER + Number(point.x) * 1000000 + Number(point.y),
			x: point.x, y: point.y, isSensorContact: true, isDubiousSignature: true
		}))];
	}

	function applySensorSpacecrafts(state, spacecrafts) {
		clearContactAnimations(state);
		state.sensorSpacecrafts = spacecrafts.map(function (spacecraft) {
			const normalized = normalizeSpacecraft(spacecraft);
			normalized.isSensorContact = true;
			return normalized;
		});
		state.sensorSpacecraftById = new Map();
		state.sensorSpacecraftByField = new Map();

		state.sensorSpacecrafts.forEach(function (spacecraft) {
			addSensorSpacecraft(state, spacecraft);
		});
	}

	function applyRealtimeStaticSpacecrafts(state, spacecrafts) {
		const spacecraftIds = new Set();
		spacecrafts.forEach(function (spacecraft) {
			if (spacecraft.isSensorContact) {
				return;
			}

			const spacecraftId = Number(spacecraft.id);
			if (!Number.isFinite(spacecraftId)) {
				return;
			}

			spacecraftIds.add(spacecraftId);
			updateStaticSpacecraft(state, spacecraft, true);
		});

		state.realtimeStaticSpacecraftIds.forEach(function (spacecraftId) {
			if (!spacecraftIds.has(spacecraftId)) {
				removeStaticSpacecraft(state, spacecraftId);
			}
		});
		state.realtimeStaticSpacecraftIds = spacecraftIds;
	}

	function removeRealtimeStaticSpacecrafts(state) {
		state.realtimeStaticSpacecraftIds.forEach(function (spacecraftId) {
			removeStaticSpacecraft(state, spacecraftId);
		});
		state.realtimeStaticSpacecraftIds = new Set();
	}

	function addSensorSpacecraft(state, spacecraft) {
		state.sensorSpacecraftById.set(spacecraft.id, spacecraft);

		const key = fieldKey(spacecraft.x, spacecraft.y);
		let entry = state.sensorSpacecraftByField.get(key);
		if (!entry) {
			entry = {
				x: spacecraft.x,
				y: spacecraft.y,
				spacecrafts: []
			};
			state.sensorSpacecraftByField.set(key, entry);
		}

		entry.spacecrafts.push(spacecraft);
	}

	function removeSensorSpacecraft(state, spacecraftId) {
		const oldSpacecraft = state.sensorSpacecraftById.get(spacecraftId);
		if (!oldSpacecraft) {
			return;
		}

		state.sensorSpacecraftById.delete(spacecraftId);
		const key = fieldKey(oldSpacecraft.x, oldSpacecraft.y);
		const entry = state.sensorSpacecraftByField.get(key);
		if (!entry) {
			return;
		}

		entry.spacecrafts = entry.spacecrafts.filter(function (spacecraft) {
			return spacecraft.id !== spacecraftId;
		});
		if (entry.spacecrafts.length === 0) {
			state.sensorSpacecraftByField.delete(key);
		}
	}

	function connectRealtimeSocket(state, data) {
		if (!data.token || !data.webSocketUrl || typeof WebSocket !== "function") {
			setStatus(state, "Livekontakte ohne WebSocket");
			return;
		}

		closeRealtimeSocket(state);
		const socket = new WebSocket(buildRealtimeWebSocketUrl(data.webSocketUrl, data.token));
		state.realtimeSocket = socket;

		socket.addEventListener("open", function () {
			state.realtimeBackoff = 1500;
			setStatus(state, "Livekontakte verbunden");
		});

		socket.addEventListener("message", function (event) {
			handleRealtimeMessage(state, event.data);
		});

		socket.addEventListener("close", function () {
			if (state.realtimeSocket === socket) {
				state.realtimeSocket = null;
				state.connectionId = "";
				state.identifiedEnemyIds.clear();
				scheduleDraw(state);
			}
			if (shouldKeepRealtimeConnection(state) && !state.realtimeConnecting) {
				setStatus(state, "Livekontakte getrennt");
				scheduleRealtimeReconnect(state);
			}
		});

		socket.addEventListener("error", function () {
			if (shouldKeepRealtimeConnection(state)) {
				setStatus(state, "Livekontakte Fehler");
			}
		});
	}

	function handleRealtimeMessage(state, rawMessage) {
		let message;
		try {
			message = JSON.parse(rawMessage);
		} catch (error) {
			return;
		}

		if (message.type === "tracking") {
			state.identifiedEnemyIds = new Set(state.showSensorContacts && Array.isArray(message.spacecraftIds) ? message.spacecraftIds.map(Number) : []);
			scheduleDraw(state);
			return;
		}

		if (message.type === "contactsSnapshot") {
			state.contactAnimations.clear();
			applySensorSpacecrafts(state, withDubiousFields(message.spacecrafts, message.dubiousFields));
			applyRealtimeStaticSpacecrafts(state, message.spacecrafts);
			scheduleDraw(state);
			return;
		}

		if (message.type === "ready") {
			state.connectionId = message.connectionId || "";
			if (Array.isArray(message.spacecrafts)) {
				state.contactAnimations.clear();
				applySensorSpacecrafts(state, withDubiousFields(message.spacecrafts, message.dubiousFields));
				applyRealtimeStaticSpacecrafts(state, message.spacecrafts);
				scheduleDraw(state);
			}
			setStatus(
				state,
				"Livekontakte verbunden (" +
				Number(message.coverageCount || 0) +
				" Sensorquellen, " +
				Number(message.coverageFieldCount || 0) +
				" Felder)"
			);
			return;
		}

		if ((message.type === "coverageChanged" || message.type === "signatureInterference") && shouldKeepRealtimeConnection(state)) {
			scheduleRealtimeCoverageRefresh(state);
			return;
		}

		if (message.type === "spacecraftState" && shouldKeepRealtimeConnection(state) && message.spacecraft) {
			const spacecraftId = Number(message.spacecraft.id);
			if (!Number.isFinite(spacecraftId)) {
				return;
			}

			state.contactAnimations.delete(spacecraftId);
			removeSensorSpacecraft(state, spacecraftId);
			updateStaticSpacecraft(state, message.spacecraft, Boolean(message.staticVisible));

			if (state.showSensorContacts && message.visible && message.spacecraft.x != null && message.spacecraft.y != null) {
				const spacecraft = normalizeSpacecraft(message.spacecraft);
				spacecraft.isSensorContact = true;
				addSensorSpacecraft(state, spacecraft);
			}

			updateTooltip(state);
			updateFieldDetails(state, state.selectedField);
			scheduleDraw(state);
			return;
		}

		if (message.type === "spacecraftRemoval" && shouldKeepRealtimeConnection(state) && message.spacecraft) {
			const removedId = Number(message.spacecraft.id);
			if (Number.isFinite(removedId)) {
				state.contactAnimations.delete(removedId);
				removeSensorSpacecraft(state, removedId);
				removeStaticSpacecraft(state, removedId);
				updateTooltip(state);
				updateFieldDetails(state, state.selectedField);
				scheduleDraw(state);
			}
			return;
		}

		if (message.type !== "spacecraftMovement" || !shouldKeepRealtimeConnection(state) || !message.spacecraft) {
			return;
		}

		const spacecraftId = Number(message.spacecraft.id);
		if (!Number.isFinite(spacecraftId)) {
			return;
		}

		const fromPoint = getMovementPoint(message.from);
		const toPoint = getMovementPoint(message.to);
		const isSensorMovement = state.showSensorContacts
			&& (Boolean(message.fromCovered) || Boolean(message.toCovered));

		removeSensorSpacecraft(state, spacecraftId);
		if (message.spacecraft.x != null && message.spacecraft.y != null) {
			updateStaticSpacecraft(state, message.spacecraft, Boolean(message.staticVisible));
		}
		if (state.showSensorContacts && message.visible && message.spacecraft.x != null && message.spacecraft.y != null) {
			const spacecraft = normalizeSpacecraft(message.spacecraft);
			spacecraft.isSensorContact = true;
			addSensorSpacecraft(state, spacecraft);
		}

		const updatedSpacecraft = getKnownSpacecraft(state, spacecraftId);
		const isStaticMovement = Boolean(message.staticVisible)
			&& updatedSpacecraft !== null
			&& isStaticSpacecraftFilterEnabled(state, updatedSpacecraft);
		if (updatedSpacecraft && fromPoint && toPoint && (isSensorMovement || isStaticMovement)) {
			const animationPoints = isSensorMovement && !isStaticMovement
				? getSensorAnimationPoints(fromPoint, toPoint, Boolean(message.fromCovered), Boolean(message.toCovered))
				: { from: fromPoint, to: toPoint };
			startContactAnimation(
				state,
				spacecraftId,
				animationPoints.from,
				animationPoints.to,
				updatedSpacecraft
			);
		}

		updateTooltip(state);
		updateFieldDetails(state, state.selectedField);
		scheduleDraw(state);
	}

	function scheduleRealtimeTokenRefresh(state, refreshAfterSeconds) {
		if (!shouldKeepRealtimeConnection(state)) {
			return;
		}

		state.realtimeTokenTimer = window.setTimeout(function () {
			if (shouldKeepRealtimeConnection(state)) {
				enableRealtimeContacts(state);
			}
		}, Math.max(30, refreshAfterSeconds) * 1000);
	}

	function scheduleRealtimeReconnect(state) {
		if (!shouldKeepRealtimeConnection(state) || state.realtimeReconnectTimer !== 0) {
			return;
		}

		const delay = state.realtimeBackoff;
		state.realtimeBackoff = Math.min(15000, state.realtimeBackoff * 1.7);
		state.realtimeReconnectTimer = window.setTimeout(function () {
			state.realtimeReconnectTimer = 0;
			enableRealtimeContacts(state);
		}, delay);
	}

	function clearRealtimeTimers(state) {
		if (state.realtimeReconnectTimer !== 0) {
			window.clearTimeout(state.realtimeReconnectTimer);
			state.realtimeReconnectTimer = 0;
		}
		if (state.realtimeTokenTimer !== 0) {
			window.clearTimeout(state.realtimeTokenTimer);
			state.realtimeTokenTimer = 0;
		}
		if (state.realtimeCoverageRefreshTimer !== 0) {
			window.clearTimeout(state.realtimeCoverageRefreshTimer);
			state.realtimeCoverageRefreshTimer = 0;
		}
	}

	function scheduleRealtimeCoverageRefresh(state) {
		if (state.realtimeCoverageRefreshTimer !== 0) {
			return;
		}

		state.realtimeCoverageRefreshTimer = window.setTimeout(function () {
			state.realtimeCoverageRefreshTimer = 0;
			if (shouldKeepRealtimeConnection(state)) {
				enableRealtimeContacts(state);
			}
		}, 100);
	}

	function closeRealtimeSocket(state) {
		state.connectionId = "";
		state.identifiedEnemyIds.clear();
		if (!state.realtimeSocket) {
			return;
		}

		const socket = state.realtimeSocket;
		state.realtimeSocket = null;
		socket.close();
	}

	function buildRealtimeWebSocketUrl(path, token) {
		const url = new URL(path, window.location.href);
		url.protocol = window.location.protocol === "https:" ? "wss:" : "ws:";
		url.searchParams.set("token", token);

		return url.toString();
	}

	function getKnownSpacecraft(state, spacecraftId) {
		return state.sensorSpacecraftById.get(spacecraftId)
			|| state.spacecraftById.get(spacecraftId)
			|| null;
	}

	function getMovementPoint(point) {
		if (!point) {
			return null;
		}

		const x = Number(point.x);
		const y = Number(point.y);
		if (!Number.isFinite(x) || !Number.isFinite(y)) {
			return null;
		}

		return { x, y };
	}

	function getSensorAnimationPoints(fromPoint, toPoint, fromCovered, toCovered) {
		const boundaryPoint = {
			x: (fromPoint.x + toPoint.x) / 2,
			y: (fromPoint.y + toPoint.y) / 2
		};

		return {
			from: fromCovered ? fromPoint : boundaryPoint,
			to: toCovered ? toPoint : boundaryPoint
		};
	}

	function isStaticSpacecraftFilterEnabled(state, spacecraft) {
		if (spacecraft.isOwn) {
			return spacecraft.type === "STATION" ? state.showOwnStations : state.showOwnShips;
		}

		return spacecraft.type === "STATION" ? state.showAllianceStations : state.showAllianceShips;
	}

	function startContactAnimation(state, spacecraftId, fromPoint, toPoint, spacecraft) {
		if (fromPoint.x === toPoint.x && fromPoint.y === toPoint.y) {
			state.contactAnimations.delete(spacecraftId);
			return;
		}

		const now = performance.now();
		const previousAnimation = state.contactAnimations.get(spacecraftId);
		const startPoint = previousAnimation ? getContactAnimationPosition(previousAnimation, now) : fromPoint;

		state.contactAnimations.set(spacecraftId, {
			id: spacecraftId,
			fromX: startPoint.x,
			fromY: startPoint.y,
			toX: toPoint.x,
			toY: toPoint.y,
			groupFromX: fromPoint.x,
			groupFromY: fromPoint.y,
			groupToX: toPoint.x,
			groupToY: toPoint.y,
			spacecraft,
			startedAt: now,
			duration: CONTACT_ANIMATION_MS
		});

		scheduleContactAnimationFrame(state);
	}

	function scheduleContactAnimationFrame(state) {
		if (state.contactAnimationFrame !== 0 || state.contactAnimations.size === 0) {
			return;
		}

		state.contactAnimationFrame = requestAnimationFrame(function () {
			state.contactAnimationFrame = 0;
			scheduleDraw(state);
			if (state.contactAnimations.size > 0) {
				scheduleContactAnimationFrame(state);
			}
		});
	}

	function clearContactAnimations(state) {
		state.contactAnimations.clear();
		if (state.contactAnimationFrame !== 0) {
			cancelAnimationFrame(state.contactAnimationFrame);
			state.contactAnimationFrame = 0;
		}
	}

	function getContactAnimationPosition(animation, now) {
		const progress = clamp((now - animation.startedAt) / animation.duration, 0, 1);
		const easedProgress = easeInOutCubic(progress);

		return {
			x: animation.fromX + (animation.toX - animation.fromX) * easedProgress,
			y: animation.fromY + (animation.toY - animation.fromY) * easedProgress
		};
	}

	function easeInOutCubic(value) {
		return value < 0.5
			? 4 * value * value * value
			: 1 - Math.pow(-2 * value + 2, 3) / 2;
	}

	async function loadBackground(state, data, loadId) {
		const background = state.root.querySelector("[data-starmap-background]");
		state.background = null;
		state.mapLoaded = false;
		if (!background?.loadMap) {
			loadMapImage(state, data.imageVersion, loadId);
			return;
		}

		background.hidden = true;
		startLoading(state, "Lade Kartenhintergrund", 45);
		let failed = false;
		const fallback = () => {
			if (failed || loadId !== state.loadId || !state.root.isConnected) return;
			failed = true;
			state.background = null;
			background.hidden = true;
			background.dispose?.();
			loadMapImage(state, data.imageVersion, loadId);
		};
		try {
			await background.loadMap(data.layer, fallback, {
				canvas: state.canvas,
				fields: state.fields,
				colors: state.colors,
				visibleRuns: data.fullyExplored ? null : state.visibleRuns,
				redraw() {
					hideTooltip(state);
					scheduleDraw(state);
				},
				fit() {
					fitToVisibleBounds(state);
					scheduleDraw(state);
				},
				select(x, y) {
					const field = getFieldAtScreen(state, x, y);
					selectField(state, field);
					return field;
				},
				center(x, y, cellSize) {
					state.scale = clamp(cellSize / state.cellSize, MIN_SCALE, MAX_SCALE);
					state.viewX = (x - 0.5) * state.cellSize - getMapViewportWidth(state) / (2 * state.scale);
					state.viewY = (y - 0.5) * state.cellSize - getMapViewportHeight(state) / (2 * state.scale);
					clampView(state);
					scheduleDraw(state);
				}
			});
			if (failed || loadId !== state.loadId || !state.root.isConnected) return;
			const mask = new Path2D();
			const size = state.cellSize;
			if (data.fullyExplored) {
				mask.rect(0, 0, state.mapPixelWidth, state.mapPixelHeight);
			} else {
				for (const run of state.visibleRuns) {
					mask.rect((run.startX - 1) * size, (run.y - 1) * size, (run.endX - run.startX + 1) * size, size);
				}
			}
			state.background = { element: background, mask, fallback };
			state.mapImage = null;
			finishMapLoad(state);
		} catch {
			fallback();
		}
	}

	function finishMapLoad(state) {
		state.mapLoaded = true;
		if (!state.viewInitialized) {
			fitToVisibleBounds(state);
			state.viewInitialized = true;
		}
		setLoadingProgress(state, 100);
		stopLoading(state);
		setStatus(state, "Karte geladen");
		scheduleDraw(state);
	}

	function loadMapImage(state, imageVersion, loadId) {
		state.mapLoaded = false;
		startLoading(state, "Lade Kartengrafik", Math.max(35, state.loadingProgress));

		const xhr = new XMLHttpRequest();
		const cancel = () => xhr.abort();
		state.signal?.addEventListener("abort", cancel, { once: true });
		xhr.onloadend = () => state.signal?.removeEventListener("abort", cancel);
		xhr.open("GET", state.imageUrl + "&v=" + encodeURIComponent(imageVersion || "0") + "&download=" + Date.now(), true);
		xhr.responseType = "blob";
		xhr.onprogress = function (event) {
			if (loadId !== state.loadId) return;
			if (event.lengthComputable && event.total > 0) {
				setLoadingProgress(state, 35 + Math.round((event.loaded / event.total) * 60));
			}
		};
		xhr.onload = function () {
			if (loadId !== state.loadId) return;
			if (xhr.status !== 200) {
				stopLoading(state);
				setStatus(state, "Bild konnte nicht geladen werden");
				return;
			}

			setLoadingProgress(state, 96);
			const image = new Image();
			const objectUrl = URL.createObjectURL(xhr.response);
			image.onload = function () {
				URL.revokeObjectURL(objectUrl);
				if (loadId !== state.loadId) return;
				state.mapImage = image;
				finishMapLoad(state);
			};
			image.onerror = function () {
				URL.revokeObjectURL(objectUrl);
				if (loadId !== state.loadId) return;
				stopLoading(state);
				setStatus(state, "Bild konnte nicht geladen werden");
			};
			image.src = objectUrl;
		};
		xhr.onerror = function () {
			if (loadId !== state.loadId) return;
			stopLoading(state);
			setStatus(state, "Bild konnte nicht geladen werden");
		};
		xhr.send();
	}

	function scheduleDraw(state) {
		if (state.drawQueued) {
			return;
		}

		state.drawQueued = true;
		requestAnimationFrame(function () {
			state.drawQueued = false;
			if (state.root.isConnected) draw(state);
		});
	}

	function draw(state) {
		const dpr = window.devicePixelRatio || 1;
		const ctx = state.ctx;
		ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
		ctx.clearRect(0, 0, state.canvasWidth, state.canvasHeight);
		const projection = state.background?.element.projection;
		if (projection) {
			try {
				drawProjected(state, ctx, projection);
				return;
			} catch {
				state.background?.fallback();
			}
		}
		ctx.fillStyle = "#000000";
		ctx.fillRect(0, 0, state.canvasWidth, state.canvasHeight);

		ctx.save();
		ctx.beginPath();
		ctx.rect(AXIS_LEFT_WIDTH, AXIS_TOP_HEIGHT, getMapViewportWidth(state), getMapViewportHeight(state));
		ctx.clip();
		ctx.translate(AXIS_LEFT_WIDTH, AXIS_TOP_HEIGHT);
		ctx.scale(state.scale, state.scale);
		ctx.translate(-state.viewX, -state.viewY);

		if (state.background) {
			const { element, mask, fallback } = state.background;
			try {
				element.updateView({
					left: AXIS_LEFT_WIDTH, top: AXIS_TOP_HEIGHT,
					width: getMapViewportWidth(state), height: getMapViewportHeight(state),
					x: state.viewX / state.cellSize, y: state.viewY / state.cellSize,
					cellSize: state.cellSize * state.scale
				});
			} catch {
				fallback();
			}
			if (state.background) {
				element.hidden = false;
				ctx.save();
				ctx.clip(mask);
				ctx.clearRect(0, 0, state.mapPixelWidth, state.mapPixelHeight);
				ctx.restore();
			}
		} else if (state.mapLoaded) {
			ctx.drawImage(state.mapImage, 0, 0, state.mapPixelWidth, state.mapPixelHeight);
		}

		if (state.showTerritory) {
			drawTerritory(state, ctx);
		}
		if (state.showEffects) {
			drawEffects(state, ctx);
		}
		if (state.showImpassable) {
			drawImpassable(state, ctx);
		}
		drawIcons(state, ctx);
		if (state.showGrid) {
			drawGrid(state, ctx);
		}
		if (state.selectedSectorId > 0) {
			drawSelectedSector(state, ctx);
		}
		if (state.showSensorCoverage) {
			drawSensorCoverage(state, ctx);
		}
		drawSpacecraftContacts(state, ctx);
		if (state.selectedField) {
			drawSelection(state, ctx, state.selectedField);
		}

		ctx.restore();
		drawAxes(state, ctx);
	}

	function drawProjected(state, ctx, projection) {
		state.background.element.hidden = false;
		projection.updateView({
			width: state.canvasWidth, height: state.canvasHeight,
			grid: state.showGrid, territory: state.showTerritory,
			effects: state.showEffects, impassable: state.showImpassable,
			sector: getSectorById(state, state.selectedSectorId),
			selection: state.selectedField,
			coverage: state.showSensorCoverage ? state.sensorCoverageRuns : null
		});
		for (const field of state.iconFields) {
			const icon = state.iconCache.get(field.icon);
			if (!icon?.naturalWidth) continue;
			const point = projection.project(field.x, field.y);
			if (!point) continue;
			const size = clamp(point.size, 5, state.cellSize);
			ctx.drawImage(icon, point.x - size / 2, point.y - size / 2, size, size);
		}
		drawSpacecraftContacts({ ...state, scale: 1, projection }, ctx);
	}

	function buildTerritoryOutlines(state) {
		const colors = new Map();
		for (const field of state.territoryFields) {
			const color = field.territoryColor;
			if (!colors.has(color)) {
				colors.set(color, { area: new Path2D(), border: new Path2D() });
			}
			const { area, border } = colors.get(color);
			const { x, y, size } = getFieldRect(state, field);
			area.rect(x, y, size, size);
			const edge = (dx, dy, x1, y1, x2, y2) => {
				const neighbor = state.fieldByKey.get(fieldKey(field.x + dx, field.y + dy));
				if (neighbor?.hasTerritory && neighbor.territoryColor === color
					&& neighbor.territoryOwnerText === field.territoryOwnerText) return;
				border.moveTo(x1, y1);
				border.lineTo(x2, y2);
			};
			edge(0, -1, x, y, x + size, y);
			edge(1, 0, x + size, y, x + size, y + size);
			edge(0, 1, x + size, y + size, x, y + size);
			edge(-1, 0, x, y + size, x, y);
		}
		return colors;
	}

	function drawTerritory(state, ctx) {
		const overview = state.background ? clamp((30 - state.cellSize * state.scale) / 14, 0, 1) : 0;
		if (overview > 0) {
			state.background.outlines ??= buildTerritoryOutlines(state);
			ctx.save();
			ctx.lineWidth = 1.2 / state.scale;
			ctx.lineCap = "square";
			for (const [color, { area, border }] of state.background.outlines) {
				ctx.fillStyle = ctx.strokeStyle = color;
				ctx.globalAlpha = 0.13 * overview;
				ctx.fill(area);
				ctx.globalAlpha = 0.82 * overview;
				ctx.stroke(border);
			}
			ctx.restore();
			if (overview === 1) return;
		}
		ctx.save();
		ctx.globalAlpha = 1 - overview;
		const lineWidth = Math.max(1, 2 / state.scale);
		ctx.lineWidth = lineWidth;
		state.territoryFields.forEach(function (field) {
			const rect = getFieldRect(state, field);
			ctx.strokeStyle = field.territoryColor;
			ctx.strokeRect(rect.x + lineWidth / 2, rect.y + lineWidth / 2, rect.size - lineWidth, rect.size - lineWidth);
		});
		ctx.restore();
	}

	function drawEffects(state, ctx) {
		const lineWidth = Math.max(1, 2 / state.scale);
		ctx.strokeStyle = state.colors.effects;
		ctx.lineWidth = lineWidth;
		state.effectFields.forEach(function (field) {
			const rect = getFieldRect(state, field);
			const inset = Math.max(2, 3 / state.scale);
			ctx.strokeRect(rect.x + inset, rect.y + inset, rect.size - inset * 2, rect.size - inset * 2);
		});
	}

	function drawImpassable(state, ctx) {
		ctx.strokeStyle = state.colors.impassable;
		ctx.lineWidth = Math.max(1, 2 / state.scale);
		state.impassableFields.forEach(function (field) {
			const rect = getFieldRect(state, field);
			const inset = Math.max(3, 4 / state.scale);
			ctx.beginPath();
			ctx.moveTo(rect.x + inset, rect.y + inset);
			ctx.lineTo(rect.x + rect.size - inset, rect.y + rect.size - inset);
			ctx.moveTo(rect.x + rect.size - inset, rect.y + inset);
			ctx.lineTo(rect.x + inset, rect.y + rect.size - inset);
			ctx.stroke();
		});
	}

	function drawIcons(state, ctx) {
		state.iconFields.forEach(function (field) {
			const icon = state.iconCache.get(field.icon);
			if (!icon || !icon.complete || icon.naturalWidth === 0) {
				return;
			}

			const rect = getFieldRect(state, field);
			ctx.drawImage(icon, rect.x + 1, rect.y + 1, rect.size - 2, rect.size - 2);
		});
	}

	function drawGrid(state, ctx) {
		if (state.scale * state.cellSize < 5) {
			return;
		}

		const startX = clamp(Math.floor(state.viewX / state.cellSize), 0, state.layerWidth);
		const endX = clamp(Math.ceil((state.viewX + getMapViewportWidth(state) / state.scale) / state.cellSize), 0, state.layerWidth);
		const startY = clamp(Math.floor(state.viewY / state.cellSize), 0, state.layerHeight);
		const endY = clamp(Math.ceil((state.viewY + getMapViewportHeight(state) / state.scale) / state.cellSize), 0, state.layerHeight);

		ctx.strokeStyle = state.colors.grid;
		ctx.lineWidth = 1 / state.scale;
		ctx.beginPath();
		for (let x = startX; x <= endX; x++) {
			const px = x * state.cellSize;
			ctx.moveTo(px, startY * state.cellSize);
			ctx.lineTo(px, endY * state.cellSize);
		}
		for (let y = startY; y <= endY; y++) {
			const py = y * state.cellSize;
			ctx.moveTo(startX * state.cellSize, py);
			ctx.lineTo(endX * state.cellSize, py);
		}
		ctx.stroke();
	}

	function drawSelection(state, ctx, field) {
		const rect = getFieldRect(state, field);
		ctx.strokeStyle = state.colors.selection;
		ctx.lineWidth = Math.max(1, 2 / state.scale);
		ctx.strokeRect(rect.x + 1, rect.y + 1, rect.size - 2, rect.size - 2);
	}

	function drawSelectedSector(state, ctx) {
		const sector = getSectorById(state, state.selectedSectorId);
		if (!sector) {
			return;
		}

		const x = (sector.startX - 1) * state.cellSize;
		const y = (sector.startY - 1) * state.cellSize;
		const width = (sector.endX - sector.startX + 1) * state.cellSize;
		const height = (sector.endY - sector.startY + 1) * state.cellSize;
		const lineWidth = Math.max(2, 3 / state.scale);

		ctx.save();
		ctx.strokeStyle = state.colors.sectorHighlight;
		ctx.lineWidth = lineWidth;
		ctx.setLineDash([8 / state.scale, 4 / state.scale]);
		ctx.strokeRect(x + lineWidth / 2, y + lineWidth / 2, width - lineWidth, height - lineWidth);
		ctx.restore();
	}

	function drawSensorCoverage(state, ctx) {
		if (state.sensorCoverageKeys.size === 0 || state.scale < 0.08) {
			return;
		}

		const bounds = getVisibleFieldBounds(state);
		const lineWidth = Math.max(1, 2 / state.scale);

		ctx.save();
		ctx.strokeStyle = state.colors.sensorCoverage;
		ctx.lineWidth = lineWidth;
		ctx.beginPath();

		state.sensorCoverageKeys.forEach(function (key) {
			const coordinates = parseFieldKey(key);
			if (!coordinates) {
				return;
			}
			if (coordinates.x < bounds.startX || coordinates.x > bounds.endX || coordinates.y < bounds.startY || coordinates.y > bounds.endY) {
				return;
			}

			const rect = getFieldRect(state, coordinates);
			const left = rect.x;
			const right = rect.x + rect.size;
			const top = rect.y;
			const bottom = rect.y + rect.size;

			if (!state.sensorCoverageKeys.has(fieldKey(coordinates.x, coordinates.y - 1))) {
				ctx.moveTo(left, top);
				ctx.lineTo(right, top);
			}
			if (!state.sensorCoverageKeys.has(fieldKey(coordinates.x + 1, coordinates.y))) {
				ctx.moveTo(right, top);
				ctx.lineTo(right, bottom);
			}
			if (!state.sensorCoverageKeys.has(fieldKey(coordinates.x, coordinates.y + 1))) {
				ctx.moveTo(right, bottom);
				ctx.lineTo(left, bottom);
			}
			if (!state.sensorCoverageKeys.has(fieldKey(coordinates.x - 1, coordinates.y))) {
				ctx.moveTo(left, bottom);
				ctx.lineTo(left, top);
			}
		});

		ctx.stroke();
		ctx.restore();
	}

	function drawSpacecraftContacts(state, ctx) {
		const now = performance.now();
		updateContactAnimations(state, now);

		if (!hasActiveSpacecraftFilter(state) || state.scale < 0.16) {
			return;
		}

		const bounds = getVisibleFieldBounds(state);
		const animatedIds = new Set(state.contactAnimations.keys());
		getSpacecraftFieldKeys(state).forEach(function (key) {
			const coordinates = parseFieldKey(key);
			if (!coordinates) {
				return;
			}
			const entry = {
				x: coordinates.x,
				y: coordinates.y
			};
			if (entry.x < bounds.startX || entry.x > bounds.endX || entry.y < bounds.startY || entry.y > bounds.endY) {
				return;
			}

			const spacecrafts = getSpacecraftsForFieldKey(state, key, animatedIds);
			if (spacecrafts.length === 0) {
				return;
			}

			const stats = getContactStatsForField(state, entry.x, entry.y, spacecrafts);
			if (stats === null) {
				return;
			}

			drawContactCount(state, ctx, entry.x, entry.y, stats);
		});

		drawContactAnimations(state, ctx, bounds, now);
	}

	function drawContactCount(state, ctx, x, y, stats) {
		const rect = getFieldRect(state, { x, y });
		drawContactCountAt(state, ctx, rect.x + rect.size / 2, rect.y + rect.size / 2, stats, 0.9);
	}

	function drawContactAnimations(state, ctx, bounds, now) {
		const animationGroups = new Map();

		state.contactAnimations.forEach(function (animation) {
			const key = getContactAnimationGroupKey(animation);
			let group = animationGroups.get(key);
			if (!group) {
				group = {
					animations: [],
					spacecrafts: []
				};
				animationGroups.set(key, group);
			}

			group.animations.push(animation);
			group.spacecrafts.push(animation.spacecraft);
		});

		animationGroups.forEach(function (group) {
			const position = getContactAnimationGroupPosition(group.animations, now);
			if (position.x < bounds.startX - 1 || position.x > bounds.endX + 1 || position.y < bounds.startY - 1 || position.y > bounds.endY + 1) {
				return;
			}

			const rect = getFieldRect(state, position);
			const progress = getContactAnimationGroupProgress(group.animations, now);
			const alpha = 0.72 + Math.sin(progress * Math.PI) * 0.23;
			const target = getContactAnimationGroupTarget(group.animations);
			const stats = getContactStatsForField(state, target.x, target.y, group.spacecrafts);
			if (stats === null) {
				return;
			}

			drawContactCountAt(
				state,
				ctx,
				rect.x + rect.size / 2,
				rect.y + rect.size / 2,
				stats,
				alpha
			);
		});
	}

	function getContactAnimationGroupKey(animation) {
		return [
			animation.groupFromX ?? animation.fromX,
			animation.groupFromY ?? animation.fromY,
			animation.groupToX ?? animation.toX,
			animation.groupToY ?? animation.toY
		].join(":");
	}

	function getContactAnimationGroupPosition(animations, now) {
		let x = 0;
		let y = 0;

		animations.forEach(function (animation) {
			const position = getContactAnimationPosition(animation, now);
			x += position.x;
			y += position.y;
		});

		return {
			x: x / animations.length,
			y: y / animations.length
		};
	}

	function getContactAnimationGroupProgress(animations, now) {
		let progress = 0;

		animations.forEach(function (animation) {
			progress += clamp((now - animation.startedAt) / animation.duration, 0, 1);
		});

		return progress / animations.length;
	}

	function getContactAnimationGroupTarget(animations) {
		const animation = animations[0];

		return {
			x: animation.groupToX ?? animation.toX,
			y: animation.groupToY ?? animation.toY
		};
	}

	function updateContactAnimations(state, now) {
		state.contactAnimations.forEach(function (animation, spacecraftId) {
			if (now - animation.startedAt >= animation.duration) {
				state.contactAnimations.delete(spacecraftId);
			}
		});
	}

	function drawContactCountAt(state, ctx, centerX, centerY, stats, alpha) {
		if (state.projection) {
			const point = state.projection.project(centerX / state.cellSize + 0.5, centerY / state.cellSize + 0.5);
			if (!point) return;
			centerX = point.x;
			centerY = point.y;
		}
		const text = getContactDisplayText(stats);
		const fontSize = 18 / state.scale;
		const radius = Math.max(10 / state.scale, state.cellSize * 0.28);
		const textColor = getContactTextColor(stats);

		ctx.save();
		ctx.globalAlpha = alpha;
		ctx.fillStyle = "rgba(8,10,14,0.78)";
		ctx.beginPath();
		ctx.arc(centerX, centerY, radius, 0, Math.PI * 2);
		ctx.fill();
		drawContactStroke(state, ctx, centerX, centerY, radius, stats);
		ctx.font = "bold " + fontSize + "px sans-serif";
		ctx.textAlign = "center";
		ctx.textBaseline = "middle";
		ctx.fillStyle = textColor;
		ctx.strokeStyle = "rgba(0,0,0,0.9)";
		ctx.lineWidth = 3 / state.scale;
		ctx.strokeText(text, centerX, centerY + 0.5 / state.scale);
		ctx.fillText(text, centerX, centerY + 0.5 / state.scale);
		ctx.restore();
	}

	function drawContactStroke(state, ctx, centerX, centerY, radius, stats) {
		const colors = getContactStrokeColors(stats);
		if (colors.length === 1) {
			ctx.strokeStyle = colors[0];
			ctx.lineWidth = 1.6 / state.scale;
			ctx.stroke();
			return;
		}

		const segments = Math.max(12, colors.length * 4);
		const gap = 0.04;

		ctx.lineWidth = 2 / state.scale;
		for (let index = 0; index < segments; index++) {
			const start = -Math.PI / 2 + index * (Math.PI * 2 / segments) + gap;
			const end = -Math.PI / 2 + (index + 1) * (Math.PI * 2 / segments) - gap;
			ctx.beginPath();
			ctx.strokeStyle = colors[index % colors.length];
			ctx.arc(centerX, centerY, radius, start, end);
			ctx.stroke();
		}
	}

	function getContactStrokeColors(stats) {
		const colors = [];
		if (stats.ownCount > 0) {
			colors.push(OWN_CONTACT_COLOR);
		}
		if (stats.friendlyCount > 0) {
			colors.push(ALLIANCE_CONTACT_COLOR);
		}
		if (stats.foreignCount > 0) {
			colors.push(FOREIGN_CONTACT_COLOR);
		}
		if (stats.enemyCount > 0) {
			colors.push(ENEMY_CONTACT_COLOR);
		}
		if (stats.isDubious) {
			colors.push(FOREIGN_CONTACT_COLOR);
		}
		if (colors.length === 0 && stats.cloakedSignatureCount > 0) {
			colors.push(FOREIGN_CONTACT_COLOR);
		}

		return colors.length === 0 ? [FOREIGN_CONTACT_COLOR] : colors;
	}

	function getContactDisplayText(stats) {
		if (stats.isDubious) {
			return "!";
		}
		if (stats.visibleCount === 0 && stats.cloakedSignatureCount > 0) {
			return "?";
		}

		return String(stats.visibleCount);
	}

	function getContactTextColor(stats) {
		if (stats.isDubious) {
			return FOREIGN_CONTACT_COLOR;
		}
		if (stats.enemyCount > 0) {
			return ENEMY_CONTACT_COLOR;
		}
		if (stats.foreignCount > 0) {
			return FOREIGN_CONTACT_COLOR;
		}
		if (stats.ownCount > 0) {
			return OWN_CONTACT_COLOR;
		}
		if (stats.cloakedSignatureCount > 0) {
			return FOREIGN_CONTACT_COLOR;
		}

		return ALLIANCE_CONTACT_COLOR;
	}

	function drawAxes(state, ctx) {
		if (!state.dataLoaded || state.canvasWidth <= AXIS_LEFT_WIDTH || state.canvasHeight <= AXIS_TOP_HEIGHT) {
			return;
		}

		const cellScreenSize = state.cellSize * state.scale;
		if (cellScreenSize <= 0) {
			return;
		}

		const tickStep = getAxisTickStep(cellScreenSize);
		const visibleStartX = Math.max(1, Math.floor(state.viewX / state.cellSize) + 1);
		const visibleEndX = Math.min(state.layerWidth, Math.ceil((state.viewX + getMapViewportWidth(state) / state.scale) / state.cellSize));
		const visibleStartY = Math.max(1, Math.floor(state.viewY / state.cellSize) + 1);
		const visibleEndY = Math.min(state.layerHeight, Math.ceil((state.viewY + getMapViewportHeight(state) / state.scale) / state.cellSize));

		ctx.save();
		ctx.setTransform(window.devicePixelRatio || 1, 0, 0, window.devicePixelRatio || 1, 0, 0);
		ctx.fillStyle = state.colors.axisBackground;
		ctx.fillRect(AXIS_LEFT_WIDTH, 0, state.canvasWidth - AXIS_LEFT_WIDTH, AXIS_TOP_HEIGHT);
		ctx.fillRect(0, AXIS_TOP_HEIGHT, AXIS_LEFT_WIDTH, state.canvasHeight - AXIS_TOP_HEIGHT);
		ctx.fillRect(0, 0, AXIS_LEFT_WIDTH, AXIS_TOP_HEIGHT);

		ctx.strokeStyle = state.colors.axisBorder;
		ctx.lineWidth = 1;
		ctx.beginPath();
		ctx.moveTo(AXIS_LEFT_WIDTH, 0);
		ctx.lineTo(AXIS_LEFT_WIDTH, state.canvasHeight);
		ctx.moveTo(0, AXIS_TOP_HEIGHT);
		ctx.lineTo(state.canvasWidth, AXIS_TOP_HEIGHT);
		ctx.stroke();

		ctx.fillStyle = state.colors.axisText;
		ctx.font = "11px sans-serif";
		ctx.textBaseline = "middle";
		const labelWidth = ctx.measureText(String(visibleEndX)).width;
		const marginX = Math.ceil(labelWidth / 2) + 1;
		const marginY = 6;
		const labelStepX = getAxisLabelStep(
			cellScreenSize,
			Math.max(AXIS_MIN_LABEL_SPACING, labelWidth + 9)
		);
		const labelStepY = getAxisLabelStep(
			cellScreenSize,
			Math.max(AXIS_MIN_LABEL_SPACING, ctx.measureText(String(visibleEndY)).width + 10)
		);

		drawAxisTicks(state, ctx, visibleStartX, visibleEndX, visibleStartY, visibleEndY, tickStep, labelStepX, labelStepY);

		ctx.textAlign = "center";
		for (let x = visibleStartX; x <= visibleEndX; x++) {
			if ((x - 1) % labelStepX !== 0 && x !== 1) {
				continue;
			}

			const screenX = AXIS_LEFT_WIDTH + ((x - 0.5) * state.cellSize - state.viewX) * state.scale;
			if (screenX < AXIS_LEFT_WIDTH + marginX || screenX > state.canvasWidth - marginX) {
				continue;
			}

			ctx.fillText(String(x), screenX, AXIS_TOP_HEIGHT / 2);
		}

		ctx.textAlign = "right";
		for (let y = visibleStartY; y <= visibleEndY; y++) {
			if ((y - 1) % labelStepY !== 0 && y !== 1) {
				continue;
			}

			const screenY = AXIS_TOP_HEIGHT + ((y - 0.5) * state.cellSize - state.viewY) * state.scale;
			if (screenY < AXIS_TOP_HEIGHT + marginY || screenY > state.canvasHeight - marginY) {
				continue;
			}

			ctx.fillText(String(y), AXIS_LEFT_WIDTH - 6, screenY);
		}

		ctx.restore();
	}

	function drawAxisTicks(state, ctx, visibleStartX, visibleEndX, visibleStartY, visibleEndY, tickStep, labelStepX, labelStepY) {
		ctx.lineWidth = 1;
		ctx.strokeStyle = state.colors.axisTick;
		ctx.beginPath();

		const firstBoundaryX = Math.max(0, Math.floor((visibleStartX - 1) / tickStep) * tickStep);
		for (let x = firstBoundaryX; x <= visibleEndX; x += tickStep) {
			const screenX = AXIS_LEFT_WIDTH + (x * state.cellSize - state.viewX) * state.scale;
			if (screenX < AXIS_LEFT_WIDTH || screenX > state.canvasWidth) {
				continue;
			}

			const isMajor = x % labelStepX === 0;
			ctx.moveTo(Math.round(screenX) + 0.5, isMajor ? 0 : AXIS_TOP_HEIGHT - 7);
			ctx.lineTo(Math.round(screenX) + 0.5, AXIS_TOP_HEIGHT);
		}

		const firstBoundaryY = Math.max(0, Math.floor((visibleStartY - 1) / tickStep) * tickStep);
		for (let y = firstBoundaryY; y <= visibleEndY; y += tickStep) {
			const screenY = AXIS_TOP_HEIGHT + (y * state.cellSize - state.viewY) * state.scale;
			if (screenY < AXIS_TOP_HEIGHT || screenY > state.canvasHeight) {
				continue;
			}

			const isMajor = y % labelStepY === 0;
			ctx.moveTo(isMajor ? 0 : AXIS_LEFT_WIDTH - 7, Math.round(screenY) + 0.5);
			ctx.lineTo(AXIS_LEFT_WIDTH, Math.round(screenY) + 0.5);
		}

		ctx.stroke();
	}

	function getAxisTickStep(cellScreenSize) {
		return getNiceAxisStep(Math.max(1, Math.ceil(AXIS_MIN_TICK_SPACING / cellScreenSize)));
	}

	function getAxisLabelStep(cellScreenSize, minSpacing) {
		return getNiceAxisStep(Math.max(1, Math.ceil(minSpacing / cellScreenSize)));
	}

	function getNiceAxisStep(rawStep) {
		const magnitude = Math.pow(10, Math.floor(Math.log10(rawStep)));
		const normalized = rawStep / magnitude;

		if (normalized <= 1) {
			return magnitude;
		}
		if (normalized <= 2) {
			return 2 * magnitude;
		}
		if (normalized <= 5) {
			return 5 * magnitude;
		}

		return 10 * magnitude;
	}

	function getFieldRect(state, field) {
		return {
			x: (field.x - 1) * state.cellSize,
			y: (field.y - 1) * state.cellSize,
			size: state.cellSize
		};
	}

	function getVisibleFieldBounds(state) {
		if (state.projection) {
			return { startX: 1, endX: state.layerWidth, startY: 1, endY: state.layerHeight };
		}
		return {
			startX: clamp(Math.floor(state.viewX / state.cellSize) + 1, 1, state.layerWidth),
			endX: clamp(Math.ceil((state.viewX + getMapViewportWidth(state) / state.scale) / state.cellSize), 1, state.layerWidth),
			startY: clamp(Math.floor(state.viewY / state.cellSize) + 1, 1, state.layerHeight),
			endY: clamp(Math.ceil((state.viewY + getMapViewportHeight(state) / state.scale) / state.cellSize), 1, state.layerHeight)
		};
	}

	function getSectorsHorizontal(state) {
		return Math.max(1, Math.ceil(state.layerWidth / getFieldsPerSection(state)));
	}

	function getSectorsVertical(state) {
		return Math.max(1, Math.ceil(state.layerHeight / getFieldsPerSection(state)));
	}

	function getFieldsPerSection(state) {
		return Math.max(1, Number(state.fieldsPerSection) || 20);
	}

	function getSectorInfoForField(state, field) {
		const fieldsPerSection = getFieldsPerSection(state);
		const sectorX = Math.ceil(field.x / fieldsPerSection);
		const sectorY = Math.ceil(field.y / fieldsPerSection);
		const id = sectorX + (sectorY - 1) * getSectorsHorizontal(state);

		return buildSectorInfo(state, id, sectorX, sectorY);
	}

	function getSectorById(state, id) {
		const sectorId = Number(id);
		const sectorsHorizontal = getSectorsHorizontal(state);
		const sectorsVertical = getSectorsVertical(state);
		const sectorCount = sectorsHorizontal * sectorsVertical;

		if (!Number.isFinite(sectorId) || sectorId < 1 || sectorId > sectorCount) {
			return null;
		}

		const sectorX = ((sectorId - 1) % sectorsHorizontal) + 1;
		const sectorY = Math.floor((sectorId - 1) / sectorsHorizontal) + 1;

		return buildSectorInfo(state, sectorId, sectorX, sectorY);
	}

	function buildSectorInfo(state, id, sectorX, sectorY) {
		const fieldsPerSection = getFieldsPerSection(state);
		const startX = (sectorX - 1) * fieldsPerSection + 1;
		const startY = (sectorY - 1) * fieldsPerSection + 1;
		const endX = Math.min(sectorX * fieldsPerSection, state.layerWidth);
		const endY = Math.min(sectorY * fieldsPerSection, state.layerHeight);

		return {
			id,
			x: sectorX,
			y: sectorY,
			startX,
			startY,
			endX,
			endY
		};
	}

	function getSectorLabel(sector) {
		return "Sektor " + sector.id + " (" + sector.startX + "|" + sector.startY + " bis " + sector.endX + "|" + sector.endY + ")";
	}

	function ensureIcon(state, src) {
		if (state.iconCache.has(src)) {
			return;
		}

		const image = new Image();
		image.onload = function () {
			scheduleDraw(state);
		};
		image.src = src;
		state.iconCache.set(src, image);
	}

	function beginDrag(state, clientX, clientY) {
		state.dragging = true;
		state.dragMoved = false;
		state.dragStartX = clientX;
		state.dragStartY = clientY;
		state.dragViewX = state.viewX;
		state.dragViewY = state.viewY;
		state.canvas.classList.add("isDragging");
		hideTooltip(state);
	}

	function updateDrag(state, clientX, clientY) {
		const deltaX = clientX - state.dragStartX;
		const deltaY = clientY - state.dragStartY;
		if (Math.abs(deltaX) > 3 || Math.abs(deltaY) > 3) {
			state.dragMoved = true;
		}
		state.viewX = state.dragViewX - deltaX / state.scale;
		state.viewY = state.dragViewY - deltaY / state.scale;
		clampView(state);
		hideTooltip(state);
		scheduleDraw(state);
	}

	function finishDrag(state, clientX, clientY) {
		state.dragging = false;
		state.canvas.classList.remove("isDragging");

		if (!state.dragMoved) {
			const point = getCanvasPoint(state, clientX, clientY);
			const field = getFieldAtScreen(state, point.x, point.y);
			selectField(state, field);
		}
	}

	function beginPinch(state, touchA, touchB) {
		const center = getTouchCenter(state, touchA, touchB);
		const mapScreenX = clamp(center.x - AXIS_LEFT_WIDTH, 0, getMapViewportWidth(state));
		const mapScreenY = clamp(center.y - AXIS_TOP_HEIGHT, 0, getMapViewportHeight(state));

		state.dragging = false;
		state.pinching = true;
		state.pinchStartDistance = getTouchDistance(touchA, touchB);
		state.pinchStartScale = state.scale;
		state.pinchWorldX = state.viewX + mapScreenX / state.scale;
		state.pinchWorldY = state.viewY + mapScreenY / state.scale;
		state.canvas.classList.add("isDragging");
		hideTooltip(state);
	}

	function updatePinch(state, touchA, touchB) {
		const distance = getTouchDistance(touchA, touchB);
		if (state.pinchStartDistance <= 0 || distance <= 0) {
			return;
		}

		const center = getTouchCenter(state, touchA, touchB);
		const mapScreenX = clamp(center.x - AXIS_LEFT_WIDTH, 0, getMapViewportWidth(state));
		const mapScreenY = clamp(center.y - AXIS_TOP_HEIGHT, 0, getMapViewportHeight(state));

		state.scale = clamp(state.pinchStartScale * (distance / state.pinchStartDistance), MIN_SCALE, MAX_SCALE);
		state.viewX = state.pinchWorldX - mapScreenX / state.scale;
		state.viewY = state.pinchWorldY - mapScreenY / state.scale;
		clampView(state);
		hideTooltip(state);
		scheduleDraw(state);
	}

	function getTouchCenter(state, touchA, touchB) {
		return getCanvasPoint(
			state,
			(touchA.clientX + touchB.clientX) / 2,
			(touchA.clientY + touchB.clientY) / 2
		);
	}

	function getTouchDistance(touchA, touchB) {
		const deltaX = touchA.clientX - touchB.clientX;
		const deltaY = touchA.clientY - touchB.clientY;

		return Math.sqrt(deltaX * deltaX + deltaY * deltaY);
	}

	function getFieldAtScreen(state, screenX, screenY) {
		const projection = state.background?.element.projection;
		if (projection) {
			const point = projection.pick(screenX, screenY);
			return point ? state.fieldByKey.get(fieldKey(point.x, point.y)) || null : null;
		}
		if (screenX < AXIS_LEFT_WIDTH || screenY < AXIS_TOP_HEIGHT || screenX > state.canvasWidth || screenY > state.canvasHeight) {
			return null;
		}

		const worldX = state.viewX + (screenX - AXIS_LEFT_WIDTH) / state.scale;
		const worldY = state.viewY + (screenY - AXIS_TOP_HEIGHT) / state.scale;
		const x = Math.floor(worldX / state.cellSize) + 1;
		const y = Math.floor(worldY / state.cellSize) + 1;

		if (x < 1 || y < 1 || x > state.layerWidth || y > state.layerHeight) {
			return null;
		}

		return state.fieldByKey.get(fieldKey(x, y)) || null;
	}

	function updateTooltip(state) {
		if (!state.dataLoaded || state.dragging) {
			hideTooltip(state);
			return;
		}

		const field = getFieldAtScreen(state, state.mouseX, state.mouseY);
		if (!field) {
			hideTooltip(state);
			return;
		}

		const html = ['<div class="userStarmapTooltipLine">Feld ' + field.x + ' | ' + field.y + "</div>"];
		const sector = getSectorInfoForField(state, field);
		html.push('<div class="userStarmapTooltipLine">' + escapeHtml(getSectorLabel(sector)) + "</div>");
		if (field.tooltip) {
			html.push('<div class="userStarmapTooltipLine">' + escapeHtml(field.tooltip).replace(/\n/g, "<br />") + "</div>");
		}
		appendTerritoryOwnerTooltipHtml(field, html);
		appendSpacecraftTooltipHtml(state, field, html);

		state.tooltip.innerHTML = html.join("");
		state.tooltip.style.display = "block";
		positionTooltip(state);
	}

	function positionTooltip(state) {
		const margin = 12;
		let left = state.mouseX + margin;
		let top = state.mouseY + margin;

		state.tooltip.style.left = left + "px";
		state.tooltip.style.top = top + "px";

		const rect = state.tooltip.getBoundingClientRect();
		const stageRect = state.canvas.parentElement.getBoundingClientRect();
		const maxLeft = stageRect.width - rect.width - margin;
		const maxTop = stageRect.height - rect.height - margin;

		if (left > maxLeft) {
			left = state.mouseX - rect.width - margin;
		}
		if (top > maxTop) {
			top = state.mouseY - rect.height - margin;
		}

		state.tooltip.style.left = Math.max(margin, left) + "px";
		state.tooltip.style.top = Math.max(margin, top) + "px";
	}

	function hideTooltip(state) {
		state.tooltip.style.display = "none";
	}

	function selectField(state, field) {
		state.selectedField = field;
		state.scanMessage = "";
		updateFieldDetails(state, field);
		scheduleDraw(state);
	}

	function updateFieldDetails(state, field) {
		if (!field) {
			state.fieldDetails.innerHTML = '<div class="userStarmapEmpty">Feld anklicken</div>';
			return;
		}

		const tooltip = field.tooltip
			? '<div class="userStarmapFieldText">' + escapeHtml(field.tooltip).replace(/\n/g, "<br />") + "</div>"
			: "";
		const sector = getSectorInfoForField(state, field);
		const sectorText = '<div class="userStarmapFieldText">' + escapeHtml(getSectorLabel(sector)) + "</div>";
		const territoryText = buildTerritoryOwnerFieldHtml(field);
		const systemButton = field.databaseId
			? '<button type="button" data-user-starmap-system="' + Number(field.databaseId) + '">Systemkarte</button>'
			: "";
		const spacecrafts = getSpacecraftsForField(state, field);
		const display = getSpacecraftsForSignatureDisplay(state, field.x, field.y, spacecrafts);
		const spacecraftHtml = buildSpacecraftDetailsHtml(display.spacecrafts.filter(isDirectlyVisibleContact));
		const snapshot = state.scanSnapshots.get(fieldKey(field.x, field.y));

		state.fieldDetails.innerHTML =
			'<div class="userStarmapFieldTitle">Feld ' + field.x + ' | ' + field.y + "</div>" +
			sectorText +
			tooltip +
			territoryText +
			systemButton +
			spacecraftHtml +
			buildUnscannedContactsHtml(display) +
			buildScanControlsHtml(state, field) +
			(snapshot ? '<div class="userStarmapPanelSubTitle">Scanstand ' + escapeHtml(formatScanTime(snapshot.scannedAt)) + "</div>" +
				(snapshot.spacecrafts.length ? buildSpacecraftDetailsHtml(snapshot.spacecrafts) : '<div class="userStarmapFieldText">Keine fremden Signaturen beim Scan</div>') : "");

		const sourceSelect = state.fieldDetails.querySelector("[data-user-starmap-scan-source]");
		if (sourceSelect) {
			sourceSelect.addEventListener("change", function () {
				state.scanSourceByField.set(fieldKey(field.x, field.y), Number(this.value));
			});
		}
		const scanButton = state.fieldDetails.querySelector("[data-user-starmap-scan]");
		if (scanButton) {
			scanButton.addEventListener("click", function () {
				scanField(state, field, Number(sourceSelect.value));
			});
		}

		const button = state.fieldDetails.querySelector("[data-user-starmap-system]");
		if (button) {
			button.addEventListener("click", function () {
				const databaseId = Number(this.dataset.userStarmapSystem);
				window.open("database.php?SHOW_ENTRY=1&cat=7&ent=" + encodeURIComponent(databaseId), "_blank", "noopener");
			});
		}
	}

	function isDirectlyVisibleContact(spacecraft) {
		return spacecraft.isOwn || spacecraft.isFriendly;
	}

	function formatScanTime(scannedAt) {
		return new Date(scannedAt * 1000).toLocaleTimeString("de-DE");
	}

	function buildUnscannedContactsHtml(display) {
		if (display.hasDubiousContacts) {
			return '<div class="userStarmapFieldText">Signaturen verschleiert. Scan erforderlich</div>';
		}
		const count = display.spacecrafts.filter(function (spacecraft) { return !isDirectlyVisibleContact(spacecraft); }).length;
		return count ? '<div class="userStarmapFieldText">Fremde Signaturen: ' + count + '. Aktuelle Kontaktdaten nur durch Scan</div>' : "";
	}

	function buildScanControlsHtml(state, field) {
		if (!state.showSensorContacts) {
			return "";
		}
		const key = fieldKey(field.x, field.y);
		const sources = Array.from(state.sensorSources.values()).filter(function (source) { return source.keys.has(key); });
		if (sources.length === 0) {
			return '<div class="userStarmapFieldText">Keine Sensorquelle für dieses Feld verfügbar</div>';
		}
		const selectedId = state.scanSourceByField.get(key);
		const selectedSource = sources.find(function (source) { return source.id === selectedId; }) ||
			sources.find(function (source) { return source.eps >= state.scanEnergyCost; }) || sources[0];
		const options = sources.map(function (source) {
			return '<option value="' + source.id + '"' + (source.id === selectedSource.id ? ' selected="selected"' : "") + '>' +
				escapeHtml(source.name) + " (" + source.eps + " EPS)" + "</option>";
		}).join("");
		return '<div class="userStarmapPanelSubTitle">Feld scannen</div>' +
			'<label class="userStarmapScanSource">Sensorquelle <select data-user-starmap-scan-source' + (state.scanPending ? " disabled" : "") + '>' + options + "</select></label>" +
			'<button type="button" data-user-starmap-scan' + (state.scanPending ? " disabled" : "") + '>' +
			(state.scanPending ? "Scan läuft…" : "Scannen (" + state.scanEnergyCost + " EPS)") + "</button>" +
			(state.scanMessage && state.scanMessageKey === key ? '<div class="userStarmapFieldText" role="status">' + escapeHtml(state.scanMessage) + "</div>" : "");
	}

	function scanField(state, field, sourceId) {
		if (state.scanPending) {
			return;
		}
		state.scanPending = true;
		state.scanMessage = "";
		state.scanMessageKey = fieldKey(field.x, field.y);
		state.scanSourceByField.set(fieldKey(field.x, field.y), sourceId);
		updateFieldDetails(state, state.selectedField);
		const connectionId = state.connectionId;
		const body = new URLSearchParams({
			connectionid: connectionId || "",
			layerid: state.layerId,
			sourceid: sourceId,
			x: field.x,
			y: field.y,
			sstr: state.sessionString
		});
		fetch(state.scanUrl, { method: "POST", body, cache: "no-store" })
			.then(function (response) {
				if (!response.ok) {
					throw new Error("Scan fehlgeschlagen");
				}
				return response.json();
			})
			.then(function (data) {
				if (data.sessionString) {
					state.sessionString = data.sessionString;
				}
				const result = data.result;
				const source = state.sensorSources.get(sourceId);
				if (source && result.eps != null) {
					source.eps = Number(result.eps);
				}
				if (!result.success) {
					state.scanMessage = result.message || "Scan fehlgeschlagen";
					return;
				}
				const key = fieldKey(result.x, result.y);
				const spacecrafts = result.spacecrafts.map(normalizeSpacecraft).sort(compareContactRelationships);
				state.scanSnapshots.set(key, { scannedAt: Number(result.scannedAt), spacecrafts });
				if (result.trackingToken && connectionId && state.connectionId === connectionId && state.realtimeSocket?.readyState === 1) {
					state.realtimeSocket.send(JSON.stringify({ type: "scan", token: result.trackingToken }));
				}
				state.scanMessage = "Scan erfolgreich";
			})
			.catch(function () {
				state.scanMessage = "Scan nicht erreichbar. Bitte erneut versuchen";
			})
			.finally(function () {
				state.scanPending = false;
				updateFieldDetails(state, state.selectedField);
				updateTooltip(state);
				scheduleDraw(state);
			});
	}

	function appendTerritoryOwnerTooltipHtml(field, html) {
		if (!field.territoryOwnerHtml) {
			return;
		}

		html.push('<div class="userStarmapTooltipLine">' + field.territoryOwnerHtml + "</div>");
	}

	function buildTerritoryOwnerFieldHtml(field) {
		if (!field.territoryOwnerHtml) {
			return "";
		}

		return '<div class="userStarmapFieldText">' + field.territoryOwnerHtml + "</div>";
	}

	function appendSpacecraftTooltipHtml(state, field, html) {
		const display = getSpacecraftsForSignatureDisplay(state, field.x, field.y, getSpacecraftsForField(state, field));
		const snapshot = state.scanSnapshots.get(fieldKey(field.x, field.y));
		const spacecrafts = display.spacecrafts.filter(isDirectlyVisibleContact);
		if (display.spacecrafts.length === 0 && !display.hasDubiousContacts && !snapshot) {
			return;
		}

		html.push('<div class="userStarmapTooltipLine"><strong>Livekontakte: ' + (display.hasDubiousContacts ? "!" : display.spacecrafts.length) + "</strong></div>");
		html.push(buildUnscannedContactsHtml(display));
		if (display.hasDubiousContacts) {
			html.push('<div class="userStarmapTooltipItem">' +
				'<span class="userStarmapTooltipName">!</span>' +
				'<span class="userStarmapTooltipMeta"> | Signaturen verschleiert</span>' +
				"</div>");
		}
		appendContactTooltipEntries(spacecrafts, html);
		if (snapshot) {
			html.push('<div class="userStarmapTooltipLine"><strong>Scanstand ' + escapeHtml(formatScanTime(snapshot.scannedAt)) + "</strong></div>");
			if (snapshot.spacecrafts.length === 0) {
				html.push('<div class="userStarmapTooltipLine">Keine fremden Signaturen beim Scan</div>');
			}
			appendContactTooltipEntries(snapshot.spacecrafts, html);
		}
	}

	function appendContactTooltipEntries(spacecrafts, html) {
		let lastGroup = "";
		spacecrafts.slice(0, TOOLTIP_ITEM_LIMIT).forEach(function (spacecraft) {
			const group = getContactRelationshipLabel(spacecraft);
			if (group !== lastGroup) {
				html.push('<div class="userStarmapTooltipLine"><strong>' + group + "</strong></div>");
				lastGroup = group;
			}
			if (spacecraft.isCloakedSignature) {
				html.push(
					'<div class="userStarmapTooltipItem">' +
					'<span class="userStarmapTooltipName">?</span>' +
					'<span class="userStarmapTooltipMeta"> | Tarnsignatur</span>' +
					"</div>"
				);
				return;
			}

			html.push(
				'<div class="userStarmapTooltipItem">' +
				'<span class="userStarmapTooltipName">' +
				spacecraft.nameHtml +
				"</span>" +
				'<span class="userStarmapTooltipMeta"> | ' +
				escapeHtml(spacecraft.rumpName || "Rumpf unbekannt") +
				" | " +
				spacecraft.userNameHtml +
				" (" +
				spacecraft.userId +
				")</span>" +
				"</div>"
			);
		});
		if (spacecrafts.length > TOOLTIP_ITEM_LIMIT) {
			html.push('<div class="userStarmapTooltipLine">+' + (spacecrafts.length - TOOLTIP_ITEM_LIMIT) + " weitere</div>");
		}
	}

	function getSpacecraftsForField(state, field) {
		if (!hasActiveSpacecraftFilter(state) || !field) {
			return [];
		}

		return getSpacecraftsForFieldKey(state, fieldKey(field.x, field.y)).sort(compareContactRelationships);
	}

	function hasActiveSpacecraftFilter(state) {
		return state.showOwnShips
			|| state.showOwnStations
			|| state.showAllianceShips
			|| state.showAllianceStations
			|| state.showSensorContacts;
	}

	function getSpacecraftFieldKeys(state) {
		const keys = new Set();
		if (state.showOwnShips || state.showOwnStations || state.showAllianceShips || state.showAllianceStations) {
			state.spacecraftByField.forEach(function (_entry, key) {
				keys.add(key);
			});
		}
		if (state.showSensorContacts) {
			state.sensorSpacecraftByField.forEach(function (_entry, key) {
				keys.add(key);
			});
		}

		return keys;
	}

	function getSpacecraftsForFieldKey(state, key, excludedIds) {
		const byId = new Map();
		const entry = state.spacecraftByField.get(key);
		if (entry && (state.showOwnShips || state.showOwnStations || state.showAllianceShips || state.showAllianceStations)) {
			getFilteredSpacecrafts(state, entry.spacecrafts).forEach(function (spacecraft) {
				if (excludedIds && excludedIds.has(spacecraft.id)) {
					return;
				}
				byId.set(spacecraft.id, spacecraft);
			});
		}

		const sensorEntry = state.sensorSpacecraftByField.get(key);
		if (sensorEntry && state.showSensorContacts) {
			sensorEntry.spacecrafts.forEach(function (spacecraft) {
				if (excludedIds && excludedIds.has(spacecraft.id)) {
					return;
				}
				byId.set(spacecraft.id, spacecraft);
			});
		}

		return Array.from(byId.values());
	}

	function getSpacecraftsForSignatureDisplay(state, x, y, spacecrafts) {
		const field = state.fieldByKey.get(fieldKey(Math.round(Number(x)), Math.round(Number(y))));
		if (!field || spacecrafts.length === 0) {
			return {
				spacecrafts,
				hasDubiousContacts: false
			};
		}

		const trustedSpacecrafts = spacecrafts.filter(isTrustedSpacecraftForSignatureEffects);
		const hasUntrustedSpacecrafts = trustedSpacecrafts.length < spacecrafts.length;

		if (fieldHasEffect(field, EFFECT_NO_SPACECRAFT_COUNT)) {
			return {
				spacecrafts: trustedSpacecrafts,
				hasDubiousContacts: false
			};
		}

		if (hasUntrustedSpacecrafts && fieldHasEffect(field, EFFECT_DUBIOUS_SPACECRAFT_COUNT)) {
			return {
				spacecrafts: trustedSpacecrafts,
				hasDubiousContacts: true
			};
		}

		return {
			spacecrafts,
			hasDubiousContacts: false
		};
	}

	function fieldHasEffect(field, effect) {
		return Array.isArray(field.effects) && field.effects.indexOf(effect) !== -1;
	}

	function isTrustedSpacecraftForSignatureEffects(spacecraft) {
		return Boolean(spacecraft.hasDetails);
	}

	function parseFieldKey(key) {
		const parts = String(key).split(":");
		if (parts.length !== 2) {
			return null;
		}

		const x = Number(parts[0]);
		const y = Number(parts[1]);
		if (!Number.isFinite(x) || !Number.isFinite(y)) {
			return null;
		}

		return { x, y };
	}

	function getFilteredSpacecrafts(state, spacecrafts) {
		return spacecrafts.filter(function (spacecraft) {
			if (spacecraft.isOwn) {
				return spacecraft.type === "STATION" ? state.showOwnStations : state.showOwnShips;
			}

			return spacecraft.type === "STATION" ? state.showAllianceStations : state.showAllianceShips;
		});
	}

	function getContactStats(spacecrafts, identifiedEnemyIds) {
		let ownCount = 0;
		let friendlyCount = 0;
		let foreignCount = 0;
		let enemyCount = 0;
		let cloakedSignatureCount = 0;
		let visibleCount = 0;

		spacecrafts.forEach(function (spacecraft) {
			if (spacecraft.isCloakedSignature) {
				cloakedSignatureCount++;
				return;
			}

			visibleCount++;
			if (spacecraft.isOwn) {
				ownCount++;
			} else if (identifiedEnemyIds?.has(spacecraft.id)) {
				enemyCount++;
			} else if (spacecraft.isFriendly) {
				friendlyCount++;
			} else {
				foreignCount++;
			}
		});

		return {
			count: spacecrafts.length,
			visibleCount,
			cloakedSignatureCount,
			ownCount,
			friendlyCount,
			foreignCount,
			enemyCount
		};
	}

	function getContactStatsForField(state, x, y, spacecrafts) {
		const display = getSpacecraftsForSignatureDisplay(state, x, y, spacecrafts);
		if (display.hasDubiousContacts) {
			return getDubiousContactStats(display.spacecrafts);
		}

		if (display.spacecrafts.length === 0) {
			return null;
		}

		const key = fieldKey(Math.round(Number(x)), Math.round(Number(y)));
		const contacts = state.sensorSpacecraftByField.get(key)?.spacecrafts || [];
		const foreignContacts = contacts.filter(function (spacecraft) { return !isDirectlyVisibleContact(spacecraft); });
		const isEnemyIdentified = foreignContacts.length > 0 && foreignContacts.every(function (spacecraft) {
			return state.identifiedEnemyIds.has(spacecraft.id);
		});
		return getContactStats(display.spacecrafts, isEnemyIdentified ? state.identifiedEnemyIds : null);
	}

	function getDubiousContactStats(trustedSpacecrafts) {
		const stats = getContactStats(trustedSpacecrafts);
		stats.isDubious = true;
		if (trustedSpacecrafts.length === 0) {
			stats.foreignCount = 1;
		}

		return stats;
	}

	function buildSpacecraftDetailsHtml(spacecrafts) {
		if (spacecrafts.length === 0) {
			return "";
		}

		let lastGroup = "";
		return '<div class="userStarmapShipList">' + spacecrafts.map(function (spacecraft) {
			const group = getContactRelationshipLabel(spacecraft);
			const heading = group !== lastGroup ? '<div class="userStarmapPanelSubTitle">' + group + "</div>" : "";
			lastGroup = group;
			return heading + buildSpacecraftEntryHtml(spacecraft);
		}).join("") + "</div>";
	}

	function getContactRelationshipRank(spacecraft) {
		return spacecraft.isOwn ? 0 : spacecraft.isFriendly ? 1 : spacecraft.isEnemy ? 3 : 2;
	}

	function getContactRelationshipLabel(spacecraft) {
		return ["Eigene", "Verbündete", "Neutral", "Feinde"][getContactRelationshipRank(spacecraft)];
	}

	function compareContactRelationships(a, b) {
		return getContactRelationshipRank(a) - getContactRelationshipRank(b) || a.id - b.id;
	}

	function buildSpacecraftEntryHtml(spacecraft) {
		if (spacecraft.isCloakedSignature) {
			return '<div class="userStarmapShipEntry">' +
				'<div class="userStarmapCloakedSignature">?</div>' +
				'<div class="userStarmapShipText">' +
				'<div class="userStarmapShipName">?</div>' +
				'<div class="userStarmapShipMeta">Tarnsignatur</div>' +
				"</div>" +
				"</div>";
		}

		const owner = spacecraft.userNameHtml + " (" + spacecraft.userId + ")";
		const location = spacecraft.inSystem && spacecraft.systemName
			? "im System " + spacecraft.systemName
			: "auf der Warpkarte";
		const baseInfo = '<div class="userStarmapShipMeta">' +
			"Rumpf: " +
			escapeHtml(spacecraft.rumpName || "Rumpf unbekannt") +
			" | Besitzer: " +
			owner +
			"</div>";

		if (!spacecraft.hasDetails) {
			return '<div class="userStarmapShipEntry">' +
				'<img src="' + escapeHtml(spacecraft.rumpImage) + '" alt="" loading="lazy" decoding="async" draggable="false" />' +
				'<div class="userStarmapShipText">' +
				'<div class="userStarmapShipName">' + spacecraft.nameHtml + "</div>" +
				baseInfo +
				"</div>" +
				"</div>";
		}

		return '<div class="userStarmapShipEntry">' +
			'<img src="' + escapeHtml(spacecraft.rumpImage) + '" alt="" loading="lazy" decoding="async" draggable="false" />' +
			'<div class="userStarmapShipText">' +
			'<div class="userStarmapShipName">' + spacecraft.nameHtml + "</div>" +
			baseInfo +
			'<div class="userStarmapShipMeta">' +
			escapeHtml(location) +
			"</div>" +
			'<div class="userStarmapShipMeta">' +
			"Hülle " +
			formatValue(spacecraft.hull, spacecraft.maxHull) +
			" | Schilde " +
			formatValue(spacecraft.shield, spacecraft.maxShield) +
			"</div>" +
			'<div class="userStarmapShipMeta">' +
			"Energie " +
			formatValue(spacecraft.eps, spacecraft.maxEps) +
			" | Warpantrieb " +
			formatValue(spacecraft.warpdrive, spacecraft.maxWarpdrive) +
			" | " +
			escapeHtml(spacecraft.alertStateName) +
			"</div>" +
			"</div>" +
			"</div>";
	}

	function formatValue(value, maxValue) {
		if (maxValue > 0) {
			return Number(value) + "/" + Number(maxValue);
		}

		return String(Number(value));
	}

	function fitToVisibleBounds(state) {
		const bounds = getVisibleBounds(state);
		const padding = VIEW_PADDING_CELLS * state.cellSize;
		const width = Math.max(state.cellSize, bounds.maxX - bounds.minX + state.cellSize + padding * 2);
		const height = Math.max(state.cellSize, bounds.maxY - bounds.minY + state.cellSize + padding * 2);
		const viewportWidth = getMapViewportWidth(state);
		const viewportHeight = getMapViewportHeight(state);
		const scale = Math.min(viewportWidth / width, viewportHeight / height);

		state.scale = clamp(scale, MIN_SCALE, MAX_SCALE);
		state.viewX = bounds.minX + (bounds.maxX - bounds.minX + state.cellSize) / 2 - viewportWidth / (2 * state.scale);
		state.viewY = bounds.minY + (bounds.maxY - bounds.minY + state.cellSize) / 2 - viewportHeight / (2 * state.scale);
		clampView(state);
	}

	function getVisibleBounds(state) {
		if (state.fields.length === 0) {
			return {
				minX: 0,
				minY: 0,
				maxX: state.mapPixelWidth,
				maxY: state.mapPixelHeight
			};
		}

		let minX = state.layerWidth;
		let maxX = 1;
		let minY = state.layerHeight;
		let maxY = 1;

		state.fields.forEach(function (field) {
			minX = Math.min(minX, field.x);
			maxX = Math.max(maxX, field.x);
			minY = Math.min(minY, field.y);
			maxY = Math.max(maxY, field.y);
		});

		return {
			minX: (minX - 1) * state.cellSize,
			minY: (minY - 1) * state.cellSize,
			maxX: (maxX - 1) * state.cellSize,
			maxY: (maxY - 1) * state.cellSize
		};
	}

	function clampView(state) {
		const visibleWidth = getMapViewportWidth(state) / state.scale;
		const visibleHeight = getMapViewportHeight(state) / state.scale;
		const maxX = state.mapPixelWidth - visibleWidth;
		const maxY = state.mapPixelHeight - visibleHeight;

		state.viewX = maxX < 0 ? maxX / 2 : clamp(state.viewX, 0, maxX);
		state.viewY = maxY < 0 ? maxY / 2 : clamp(state.viewY, 0, maxY);
	}

	function zoomAtViewportCenter(state, zoomFactor) {
		const projection = state.background?.element.projection;
		if (projection) return projection.zoom(zoomFactor);
		zoomAtScreenPoint(
			state,
			AXIS_LEFT_WIDTH + getMapViewportWidth(state) / 2,
			AXIS_TOP_HEIGHT + getMapViewportHeight(state) / 2,
			zoomFactor
		);
	}

	function zoomAtScreenPoint(state, screenX, screenY, zoomFactor) {
		const mapScreenX = clamp(screenX - AXIS_LEFT_WIDTH, 0, getMapViewportWidth(state));
		const mapScreenY = clamp(screenY - AXIS_TOP_HEIGHT, 0, getMapViewportHeight(state));
		const worldX = state.viewX + mapScreenX / state.scale;
		const worldY = state.viewY + mapScreenY / state.scale;

		state.scale = clamp(state.scale * zoomFactor, MIN_SCALE, MAX_SCALE);
		state.viewX = worldX - mapScreenX / state.scale;
		state.viewY = worldY - mapScreenY / state.scale;
		clampView(state);
		updateTooltip(state);
		scheduleDraw(state);
	}

	function startLoading(state, label, progress) {
		state.loadingLabel = label;
		state.loadingProgress = clamp(progress, 0, 100);
		showLoading(state);
		updateLoadingText(state);
		if (state.loadingTimer === 0) {
			state.loadingTimer = window.setInterval(function () {
				state.loadingDots = state.loadingDots >= 3 ? 1 : state.loadingDots + 1;
				updateLoadingText(state);
			}, 350);
		}
	}

	function setLoadingProgress(state, progress) {
		state.loadingProgress = clamp(progress, 0, 100);
		updateLoadingText(state);
	}

	function updateLoadingText(state) {
		state.loading.textContent = state.loadingLabel + ".".repeat(state.loadingDots) + " " + Math.round(state.loadingProgress) + "%";
	}

	function showLoading(state) {
		state.loading.style.display = "flex";
	}

	function stopLoading(state) {
		if (state.loadingTimer !== 0) {
			window.clearInterval(state.loadingTimer);
			state.loadingTimer = 0;
		}
		state.loading.style.display = "none";
	}

	function setStatus(state, text) {
		state.status.textContent = text;
	}

	window.initUserStarmap = initUserStarmap;

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", initUserStarmap);
	} else {
		initUserStarmap();
	}
})();
