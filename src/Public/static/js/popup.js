const ID = "popupWindow";
const CONTENT_ID = "popupContent";

var currentPopupType = null;
let popupDrag = null;

function isPopupOpen() {
	const popup = document.getElementById(ID);
	return popup !== null && popup.style.display !== 'none';
}

function getCurrentPopupType() {
	return currentPopupType;
}


function showPopup(width = null, posX = null, posY = null, relative = true) {

	const popup = document.getElementById(ID);
	popup.style.display = 'block';

	if (width) {
		popup.style.width = width + 'px';
	} else {
		popup.style.width = null;
	}

	if (posX === null || posY === null) {
		return;
	}

	if (relative) {
		var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
		var scrollLeft = window.pageXOffset || document.documentElement.scrollLeft;

		posX += scrollLeft;
		posY += scrollTop;
	}

	const viewportWidth = window.innerWidth || document.documentElement.clientWidth;
	const popupWidth = popup.offsetWidth;
	const currentScrollLeft = window.pageXOffset || document.documentElement.scrollLeft;

	if (popupWidth <= viewportWidth) {
		const minLeft = currentScrollLeft;
		const maxLeft = currentScrollLeft + viewportWidth - popupWidth;

		posX = Math.max(minLeft, Math.min(posX, maxLeft));
	} else {
		posX = Math.max(currentScrollLeft, posX);
	}

	popup.style.left = posX + 'px';
	popup.style.top = posY + 'px';
}
function hidePopup() {
	popupDrag?.abort();
	$(ID).style.display = 'none';
	currentPopupType = null;
}

function enablePopupDrag() {
	popupDrag?.abort();
	document.getElementById('popup-drag')?.addEventListener('mousedown', startPopupDrag);
}

function startPopupDrag(event) {
	if (event.button !== 0) return;
	const popup = document.getElementById(ID);
	if (!popup) return;
	popupDrag?.abort();
	const drag = new AbortController();
	popupDrag = drag;
	const { signal } = drag;
	const rect = popup.getBoundingClientRect();
	const offsetX = event.clientX - rect.left;
	const offsetY = event.clientY - rect.top;
	const selection = document.body.style.userSelect;
	document.body.style.userSelect = 'none';
	signal.addEventListener('abort', () => {
		document.body.style.userSelect = selection;
		popupDrag = null;
	}, { once: true });

	document.addEventListener('mousemove', (e) => {
		const scrollLeft = window.pageXOffset || document.documentElement.scrollLeft;
		const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

		popup.style.left = (e.clientX - offsetX + scrollLeft) + 'px';
		popup.style.top = (e.clientY - offsetY + scrollTop) + 'px';
	}, { signal });
	const stop = () => drag.abort();
	document.addEventListener('mouseup', stop, { signal });
	window.addEventListener('blur', stop, { signal });
}

function updatePopupAtElement(element, url, width, popupType = null) {

	var posX = null;
	var posY = null;

	if (element) {
		var pos = findObject(element);
		posX = pos[0];
		posY = pos[1];
	} else {
		posX = window.scrollX;
		posY = window.scrollY;
	}

	updatePopup(url, width, posX, posY, false, element !== null, popupType);
}

function updatePopup(url, width = null, posX = null, posY = null, relative = true, hide = true, popupType = null) {
	if (hide) {
		hidePopup();
	}

	if (url) {
		new Ajax.Updater(CONTENT_ID, url, {
			onComplete: function (response) {
				if (popupType === 'systemSettings') {
					const message = document.querySelector('#popupContent > #result');
					const result = document.querySelector('#innerContent #result');
					if (message && result) {
						closeAjaxWindow();
						result.replaceWith(message);
						message.scrollIntoView({ block: 'nearest' });
						return;
					}
				}
				enablePopupDrag();
				showPopup(width, posX, posY, relative);
				currentPopupType = popupType;
			},
			method: "get",
			evalScripts: true
		});
	} else {
		enablePopupDrag();
		showPopup(width, posX, posY, relative);
		currentPopupType = popupType;
	}
}

var isAjaxMandatory = false;

function setAjaxMandatory(isMandatory) {
	isAjaxMandatory = isMandatory;
}

var closeAjaxCallbacks = new Array();
var closeAjaxCallbacksMandatory = new Array();
var isClosingAjaxWindow = false;

function closeAjaxWindow() {
	if (isClosingAjaxWindow || isAjaxMandatory) {
		return;
	}
	isClosingAjaxWindow = true;

	for (index = 0; index < closeAjaxCallbacks.length; index++) {
		closeAjaxCallbacks[index]();
	}
	for (index = 0; index < closeAjaxCallbacksMandatory.length; index++) {
		closeAjaxCallbacksMandatory[index]();
	}

	clearAjaxCallbacks();
	closeAjaxCallbacksMandatory = new Array();

	hidePopup();
	isClosingAjaxWindow = false;
}

function clearAjaxCallbacks() {
	closeAjaxCallbacks = new Array();
}
