(function () {
	'use strict';

	const ajax = (window.EmblemStudio && window.EmblemStudio.ajaxUrl) || '/wp-admin/admin-ajax.php';
	const postId = (window.EmblemStudio && window.EmblemStudio.postId) || 0;
	const IN_ADMIN_FRAME = (function () {
		if (window.top === window.self) return false;
		try {
			if (window.top.location.pathname.indexOf('/wp-admin/') !== -1) return true;
		} catch (e) { }
		return String(document.referrer || '').indexOf('/wp-admin/') !== -1;
	})();


	const BOOT_CSS = ':host{all:initial!important;display:block!important;width:100%!important;box-sizing:border-box!important;isolation:isolate!important;}';

	const IBEAM = "url(\"data:image/svg+xml,%3Csvg%20xmlns='http://www.w3.org/2000/svg'%20width='16'%20height='16'%3E%3Cg%20fill='none'%20stroke-linecap='round'%3E%3Cpath%20stroke='%23ffffff'%20stroke-width='2'%20stroke-opacity='0.85'%20d='M7%202.5h3M7%2014.5h3M8.5%202.5v12'/%3E%3Cpath%20stroke='%2352585b'%20stroke-width='1'%20d='M7%202.5h3M7%2014.5h3M8.5%202.5v12'/%3E%3C/g%3E%3C/svg%3E\") 8 8, text";
	const TEXTY = 'input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]):not([type=reset]):not([type=file]):not([type=color]):not([type=range]):not([type=image]),textarea,[contenteditable]';
	const FIELD_CSS = ':where(' + TEXTY + '){cursor:' + IBEAM + ';}';
	const FIELD_CSS_SCOPED = ':where(.esf-host) :where(' + TEXTY + '){cursor:' + IBEAM + ';}';

	const CENTER_CSS = ':where(.esf-form){margin-inline:auto;}';
	const CENTER_CSS_SCOPED = ':where(.esf-host) :where(.esf-form){margin-inline:auto;}';

	const ERROR_CSS = ':where(.esf-error,.esf-field-error){color:var(--es-error-color,#b32d2e);font-size:.85em;margin-top:.5rem;}:where(.esf-field-error){margin-top:.25rem;}';
	const ERROR_CSS_SCOPED = ERROR_CSS.replace(/:where/g, ':where(.esf-host) :where');

	const SUBMIT_BEAT_MS = 1000;

	function busyCss(scoped) {
		const p = scoped ? ':where(.esf-host) ' : '';
		return '@keyframes es-btn-spin{to{transform:rotate(360deg)}}'
			+ p + ':where(.esf-submitting [type="submit"]){cursor:progress;opacity:.72;}'
			+ p + ':where(.esf-submitting button[type="submit"])::after{content:"";display:inline-block;'
			+ 'width:.85em;height:.85em;margin-inline-start:.55em;vertical-align:-.12em;'
			+ 'border:2px solid currentColor;border-top-color:transparent;border-radius:50%;'
			+ 'animation:es-btn-spin .6s linear infinite;}'
			+ '@media (prefers-reduced-motion:reduce){' + p
			+ ':where(.esf-submitting button[type="submit"])::after{animation-duration:2.4s;}}';
	}

	var _esFontsLoaded = {};
	function loadFontImport(rule) {
		if (/^\s*@charset/i.test(rule)) return;
		var hm = /url\(\s*['"]?([^'")]+)['"]?\s*\)|@import\s+['"]([^'"]+)['"]/i.exec(rule);
		var href = hm ? (hm[1] || hm[2]) : '';
		if (!href || _esFontsLoaded[href]) return;
		_esFontsLoaded[href] = true;
		var link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = href;
		link.media = 'print';
		link.onload = function () { this.media = 'all'; };
		(document.head || document.documentElement).appendChild(link);
	}
	var _esLiftedFontFaceRules = {};
	var _esFontFaceStyleEl = null;
	function _esHashStr(s) {
		var h = 5381;
		for (var i = 0; i < s.length; i++) h = (h * 33) ^ s.charCodeAt(i);
		return (h >>> 0).toString(36);
	}
	function _esEscapeRegExp(s) {
		return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
	}
	function scopeAndLiftFontFaces(css) {
		var blockRe = /@font-face\s*\{[^{}]*\}/gi;
		var familyRe = /font-family\s*:\s*(['"]?)([^;'"]+?)\1\s*;/i;
		var blocksByFamily = {};
		var m;
		while ((m = blockRe.exec(css)) !== null) {
			var fm = familyRe.exec(m[0]);
			if (!fm) continue;
			var family = fm[2].trim();
			if (!blocksByFamily[family]) blocksByFamily[family] = [];
			blocksByFamily[family].push(m[0]);
		}
		var families = Object.keys(blocksByFamily);
		if (!families.length) return css;
		for (var fi = 0; fi < families.length; fi++) {
			var fam = families[fi];
			var scoped = fam + '__es' + _esHashStr(blocksByFamily[fam].join('\n'));
			var nameRe = new RegExp("(['\"]?)\\b" + _esEscapeRegExp(fam) + "\\b\\1", 'g');
			css = css.replace(/(^|[;{\s])(font-family|font)(\s*:)([^;{}]*)/gi, function(_d, pre, prop, colon, val){
				return pre + prop + colon + val.replace(nameRe, function(_all, q){ return q + scoped + q; });
			});
		}
		return css.replace(blockRe, function (block) {
			if (!_esLiftedFontFaceRules[block]) {
				_esLiftedFontFaceRules[block] = true;
				if (!_esFontFaceStyleEl) {
					_esFontFaceStyleEl = document.createElement('style');
					_esFontFaceStyleEl.setAttribute('data-es-lifted-fonts', '');
					(document.head || document.documentElement).appendChild(_esFontFaceStyleEl);
				}
				_esFontFaceStyleEl.appendChild(document.createTextNode(block));
			}
			return '';
		});
	}
	function prepareCss(css, withBoot) {
		css = css || '';
		css = scopeAndLiftFontFaces(css);
		var re = /^\s*(?:\/\*[^*]*\*+(?:[^\/*][^*]*\*+)*\/\s*)*(@charset\b[^;]*;|@import\b(?:\s*url\()?\s*(?:'[^']*'|"[^"]*"|[^;'")]*)(?:\s*\))?\s*[^;]*;)/i;
		var m;
		while ((m = re.exec(css)) !== null) {
			loadFontImport(m[1]);
			css = css.slice(m.index + m[0].length);
		}
		return (withBoot ? BOOT_CSS + FIELD_CSS + CENTER_CSS + ERROR_CSS : FIELD_CSS_SCOPED + CENTER_CSS_SCOPED + ERROR_CSS_SCOPED) + busyCss(!withBoot) + css;
	}

	function dismissKey(formId, shell) {
		return 'esf_dismissed_' + shell + '_' + formId;
	}
	function isShellSuppressed(formId, shell) {
		try {
			const raw = localStorage.getItem(dismissKey(formId, shell));
			if (!raw) return false;
			const data = JSON.parse(raw);
			if (data && data.until === 'forever') return true;
			if (data && typeof data.until === 'number' && Date.now() < data.until) return true;
			localStorage.removeItem(dismissKey(formId, shell));
			return false;
		} catch (e) { return false; }
	}
	function markShellDismissed(formId, shell, behavior, hours) {
		try {
			if (behavior === 'never') {
				localStorage.setItem(dismissKey(formId, shell), JSON.stringify({ until: 'forever' }));
			} else if (behavior === 'hide_hours') {
				const ms = Math.max(1, +hours || 24) * 3600 * 1000;
				localStorage.setItem(dismissKey(formId, shell), JSON.stringify({ until: Date.now() + ms }));
			}
		} catch (e) { }
	}

	function ready(fn) {
		if (document.readyState !== 'loading') fn();
		else document.addEventListener('DOMContentLoaded', fn);
	}

	let geoPromise = null;
	function fetchGeo() {
		if (geoPromise) return geoPromise;
		geoPromise = (async () => {
			const data = {};
			try { data.timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}

			if (window.EmblemStudio && window.EmblemStudio.preview) return data;

			if (window.EmblemStudio && typeof window.EmblemStudio.autofill === 'function') {
				try {
					const ov = await window.EmblemStudio.autofill();
					if (ov && typeof ov === 'object') return Object.assign(data, ov);
				} catch (e) { }
			}

			return data;
		})();
		return geoPromise;
	}

	async function enrichWithGeo(formData) {
		let geo = null;
		try {
			geo = await Promise.race([
				fetchGeo(),
				new Promise(resolve => setTimeout(() => resolve(null), 1500)),
			]);
		} catch (e) { return; }
		if (!geo) return;
		const autoKeys = ['country', 'country_name', 'state', 'state_name', 'city', 'postcode', 'timezone'];
		for (const k of autoKeys) {
			if (geo[k]) formData.append('__es_geo_' + k, geo[k]);
		}
	}

	const ES_DATA_TOKEN = /\{\{\s*(html:)?\s*([A-Za-z][A-Za-z0-9_-]*(?:\.[A-Za-z0-9_-]+)*)\s*(?:\|([^{}]*))?\}\}/g;
	const ES_DATA_SKIP_ATTR = /^(on.*|id|name|type|srcdoc|data-es-step|data-es-track|data-esf-.*)$/i;
	const ES_DATA_URL_ATTR = /^(href|src|action|formaction|poster|data|xlink:href)$/i;
	const ES_DATA_CONSENT = /consent|gdpr|privacy|terms|agree/i;
	const ES_DATA_DROP = /^(script|style|iframe|frame|object|embed|template|noscript|svg|math|form|input|button|select|textarea|link|meta|base|title|xmp|noembed|noframes|plaintext)$/i;
	const ES_DATA_KEEP = /^(a|abbr|b|blockquote|br|caption|code|div|dd|del|dl|dt|em|figcaption|figure|h[1-6]|hr|i|img|ins|li|mark|ol|p|pre|s|small|span|strong|sub|sup|table|tbody|td|tfoot|th|thead|time|tr|u|ul)$/i;
	const ES_DATA_KEEP_ATTR = /^(class|title|alt|width|height|colspan|rowspan|dir|lang|role|datetime|loading|aria-[a-z]+)$/i;
	const esDataStore = { data: {}, fields: {}, dataFor: {}, fieldsFor: {}, mounted: [] };
	let esDataFilling = 0;
	const esDataHas = function (o, k) { return Object.prototype.hasOwnProperty.call(o, k); };
	const esDataObj = function (o) { return o && typeof o === 'object' && !Array.isArray(o) ? o : {}; };

	function esDataGet(data, name) {
		const step = function (o, k) {
			if (!o || typeof o !== 'object') return undefined;
			if (esDataHas(o, k)) return o[k];
			const low = k.toLowerCase();
			const hit = Object.keys(o).filter(function (x) { return x.toLowerCase() === low; })[0];
			return hit === undefined ? undefined : o[hit];
		};
		let v = step(data, name);
		if (v === undefined && name.indexOf('.') !== -1) v = name.split('.').reduce(step, data);
		if (Array.isArray(v)) v = v.join(', ');
		return typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean' ? String(v) : '';
	}

	function esDataParts(src) {
		const parts = [];
		let at = 0;
		String(src).replace(ES_DATA_TOKEN, function (all, html, name, fallback, pos) {
			if (pos > at) parts.push(src.slice(at, pos));
			parts.push({ name: name, html: !!html, fallback: (fallback || '').trim() });
			at = pos + all.length;
			return all;
		});
		if (!parts.length) return null;
		if (at < src.length) parts.push(src.slice(at));
		return parts;
	}

	function esDataJoin(parts, data, encode) {
		let out = '';
		parts.forEach(function (p) {
			if (typeof p === 'string') { out += p; return; }
			const v = (data && esDataGet(data, p.name)) || p.fallback;
			out += encode ? encode(v, out) : v;
		});
		return out;
	}

	function esDataBadUrl(value, image) {
		const v = String(value).replace(/[\u0000-\u0020\u007f]+/g, '').toLowerCase();
		if (image && /^data:image\//.test(v)) return false;
		return /^(javascript|vbscript|livescript|data):/.test(v);
	}

	function esDataSetAttr(el, name, parts, data) {
		const url = ES_DATA_URL_ATTR.test(name);
		const value = esDataJoin(parts, data, url
			? function (v, before) { return /[?#]/.test(before) ? encodeURIComponent(v) : v; }
			: name === 'style' ? function (v) { return v.replace(/[;{}]/g, ''); } : null);
		if (url && (esDataBadUrl(value, el.tagName === 'IMG') || value === '')) el.removeAttribute(name);
		else el.setAttribute(name, value);
	}

	function esDataHtml(value) {
		const tpl = document.createElement('template');
		tpl.innerHTML = String(value);
		const copy = function (from, to) {
			Array.prototype.forEach.call(from.childNodes, function (n) {
				if (n.nodeType === 3) { to.appendChild(document.createTextNode(n.data)); return; }
				if (n.nodeType !== 1 || ES_DATA_DROP.test(n.localName)) return;
				if (!ES_DATA_KEEP.test(n.localName)) { copy(n, to); return; }
				const el = document.createElement(n.localName);
				Array.prototype.forEach.call(n.attributes, function (a) {
					if (ES_DATA_KEEP_ATTR.test(a.name)) el.setAttribute(a.name, a.value);
				});
				if (el.localName === 'a' && n.hasAttribute('href') && !esDataBadUrl(n.getAttribute('href'))) {
					el.setAttribute('href', n.getAttribute('href'));
					if (n.getAttribute('target') === '_blank') { el.target = '_blank'; el.rel = 'noopener'; }
				}
				if (el.localName === 'img' && n.hasAttribute('src') && !esDataBadUrl(n.getAttribute('src'), true)) {
					el.setAttribute('src', n.getAttribute('src'));
				}
				if (n.hasAttribute('style') && !/url\s*\(|\\/i.test(n.getAttribute('style'))) {
					el.style.cssText = n.getAttribute('style');
					['position', 'z-index'].forEach(function (p) { el.style.removeProperty(p); });
				}
				copy(n, el);
				to.appendChild(el);
			});
		};
		const out = document.createDocumentFragment();
		copy(tpl.content, out);
		return out;
	}

	function esDataBind(root) {
		const binds = [];
		const texts = [];
		const walk = document.createTreeWalker(root, 5 );
		while (walk.nextNode()) {
			const n = walk.currentNode;
			if (n.nodeType === 3) {
				const tag = n.parentNode && n.parentNode.localName;
				if (n.data.indexOf('{{') !== -1 && tag !== 'style' && tag !== 'script') texts.push(n);
				continue;
			}
			Array.prototype.slice.call(n.attributes).forEach(function (a) {
				if (ES_DATA_SKIP_ATTR.test(a.name)) return;
				const raw = !ES_DATA_URL_ATTR.test(a.name) ? a.value : a.value.replace(/(?:%7B%7B|\{\{).*?(?:%7D%7D|\}\})/gi, function (t) {
					try { return decodeURIComponent(t); } catch (e) { return t; }
				});
				const parts = raw.indexOf('{{') === -1 ? null : esDataParts(raw);
				if (!parts) return;
				(n._esDataAttrs = n._esDataAttrs || {})[a.name] = esDataJoin(parts, null);
				binds.push(function (data) { esDataSetAttr(n, a.name, parts, data); });
			});
		}
		texts.forEach(function (n) {
			const parts = esDataParts(n.data);
			if (!parts) return;
			const plainOnly = /^(textarea|option|title)$/.test(n.parentNode.localName || '');
			if (plainOnly || !parts.some(function (p) { return p.html; })) {
				n._esDataLabel = esDataJoin(parts, null);
				binds.push(function (data) { const t = esDataJoin(parts, data); if (n.data !== t) n.data = t; });
				return;
			}
			parts.forEach(function (p) {
				if (!p.html) {
					const t = document.createTextNode('');
					t._esDataLabel = esDataJoin([p], null);
					n.parentNode.insertBefore(t, n);
					binds.push(function (data) { t.data = esDataJoin([p], data); });
					return;
				}
				const box = document.createElement('span');
				box.setAttribute('data-es-html', p.name);
				box.style.display = 'contents';
				box._esDataLabel = p.fallback;
				n.parentNode.insertBefore(box, n);
				binds.push(function (data) {
					const v = esDataGet(data, p.name);
					box.textContent = v ? '' : p.fallback;
					if (v) box.appendChild(esDataHtml(v));
				});
			});
			n.parentNode.removeChild(n);
		});
		return binds;
	}

	function esDataLabel(el) {
		const read = function (n) {
			if (typeof n._esDataLabel === 'string') return n._esDataLabel;
			if (n.nodeType === 3) return n.data;
			return n.nodeType === 1 ? Array.prototype.map.call(n.childNodes, read).join('') : '';
		};
		const attr = function (name) {
			return el._esDataAttrs && esDataHas(el._esDataAttrs, name) ? el._esDataAttrs[name] : el.getAttribute(name);
		};
		return read(el) || attr('aria-label') || attr('value') || '';
	}

	function esDataCssNames(text) {
		const names = {};
		String(text || '').replace(/--es-data-([A-Za-z0-9_-]+)/g, function (all, n) { names[n] = true; return all; });
		return Object.keys(names);
	}

	function esDataFor(m, kind) {
		const es = window.EmblemStudio || {};
		const store = esDataStore;
		return Object.assign({}, esDataObj(es[kind]), store[kind], store[kind + 'For'][m.key], esDataObj((m.host._esOwnData || {})[kind]));
	}

	function esDataPaint(m) {
		if (!m.binds.length && !m.css.length) return;
		const data = esDataFor(m, 'data');
		m.binds.forEach(function (fill) { fill(data); });
		if (m.live) esDataPaintCss(m, data);
	}

	function esDataPaintCss(m, data) {
		m.css.forEach(function (n) {
			const v = esDataGet(data, n) || esDataGet(data, n.replace(/-/g, '.'));
			if (v) m.host.style.setProperty('--es-data-' + n, v);
			else m.host.style.removeProperty('--es-data-' + n);
		});
	}

	function esFieldMatchOption(select, want) {
		const w = String(want);
		const opts = Array.prototype.slice.call(select.options);
		return opts.filter(function (o) { return o.value === w; })[0]
			|| opts.filter(function (o) { return o.text.trim().toLowerCase() === w.trim().toLowerCase(); })[0] || null;
	}

	function esFieldFill(m, name, value, overwrite) {
		const bare = name.replace(/\[\]$/, '');
		let els = Array.prototype.filter.call(m.root.querySelectorAll('input, select, textarea'), function (el) {
			return (el.name === bare || el.name === bare + '[]') && bare !== 'esf_hp'
				&& !/^(submit|button|reset|image|file|password)$/.test(el.type);
		});
		if (!els.length) return 'no-such-field';
		const ticks = els.filter(function (el) { return el.type === 'checkbox' || el.type === 'radio'; });
		if (ticks.length) els = ticks;
		if (ticks.some(function (el) {
			return el.hasAttribute('data-esf-consent') || (el.type === 'checkbox' && ES_DATA_CONSENT.test(bare));
		})) return 'consent';
		if (m.touched[bare] && !overwrite) return 'visitor-changed';

		const empty = value === null || value === undefined || value === '';
		const list = (Array.isArray(value) ? value : empty ? [] : [value]).map(String);
		const changed = [];
		const put = function (el, prop, to) {
			if (el[prop] === to) return;
			el[prop] = to;
			if (changed.indexOf(el) === -1) changed.push(el);
		};

		if (ticks.length) {
			let on = ticks.filter(function (el) { return list.indexOf(el.value) !== -1; });
			const yesNo = ticks[0].type === 'checkbox' && !Array.isArray(value) && !empty && !on.length;
			if (yesNo && (value === true || (ticks.length === 1 && /^(1|true|yes|on)$/i.test(list[0])))) on = ticks;
			else if (value !== false && !(yesNo && /^(0|false|no|off)$/i.test(list[0])) && list.length && !on.length) return 'no-such-option';
			if (ticks[0].type === 'radio') on = on.slice(0, 1);
			ticks.forEach(function (el) { put(el, 'checked', on.indexOf(el) !== -1); });
		} else {
			for (let i = 0; i < els.length; i++) {
				const el = els[i];
				if (el.tagName === 'SELECT') {
					const picks = list.map(function (w) { return esFieldMatchOption(el, w); }).filter(Boolean);
					if (list.length && !picks.length) return 'no-such-option';
					if (el.multiple) {
						Array.prototype.forEach.call(el.options, function (o) {
							const want = picks.indexOf(o) !== -1;
							if (o.selected !== want) { o.selected = want; if (changed.indexOf(el) === -1) changed.push(el); }
						});
					} else {
						put(el, 'selectedIndex', picks.length ? picks[0].index : (esFieldMatchOption(el, '') || { index: 0 }).index);
					}
					continue;
				}
				const text = Array.isArray(value) && els.length > 1 ? (list[i] || '') : list.join(', ');
				const before = el.value;
				put(el, 'value', text);
				if (text !== '' && el.value === '') { el.value = before; return 'invalid-value'; }
			}
		}
		esDataFilling++;
		try {
			changed.forEach(function (el) {
				el.dispatchEvent(new Event('input', { bubbles: true }));
				el.dispatchEvent(new Event('change', { bubbles: true }));
			});
		} finally { esDataFilling--; }
		return '';
	}

	const ES_FIELD_WHY = {
		'no-such-field': 'the asset has no field with that name',
		'no-such-option': 'that field has no such option',
		'invalid-value': 'the field cannot hold that value (a date must be written 2026-12-31)',
		consent: 'a consent checkbox must be ticked by the visitor',
		'visitor-changed': 'the visitor already changed it',
		waiting: 'the asset is not on the page yet; it is filled when it appears'
	};

	function esFieldsApply(list, fields, overwrite) {
		const report = { filled: [], skipped: [] };
		Object.keys(fields).forEach(function (name) {
			let reason = 'waiting';
			list.forEach(function (m) {
				const r = esFieldFill(m, name, fields[name], overwrite);
				if (reason !== '' && (r === '' || reason === 'waiting' || reason === 'no-such-field')) reason = r;
			});
			if (reason === '') report.filled.push(name);
			else report.skipped.push({ name: name, reason: reason, why: ES_FIELD_WHY[reason] });
		});
		return report;
	}

	function esDataMounted(key) {
		esDataStore.mounted = esDataStore.mounted.filter(function (m) {
			return m.host.isConnected || !/esf-(popup|ribbon|slide-in)-host/.test(m.host.className);
		});
		return esDataStore.mounted.filter(function (m) { return !key || m.key === key; });
	}

	function esDataMount(host, content, css) {
		const m = { host: host, root: content, key: host.getAttribute('data-esf-id') || '', touched: {} };
		m.css = esDataCssNames(css);
		content.querySelectorAll('[style*="--es-data-"], style').forEach(function (el) {
			esDataCssNames(el.localName === 'style' ? el.textContent : el.getAttribute('style')).forEach(function (n) {
				if (m.css.indexOf(n) === -1) m.css.push(n);
			});
		});
		m.binds = esDataBind(content);
		esDataPaint(m);
		return m;
	}

	function esDataReady(m, root) {
		m.root = root;
		m.live = true;
		if (m.css.length) {
			void m.host.offsetHeight;
			esDataPaintCss(m, esDataFor(m, 'data'));
		}
		esDataStore.mounted.push(m);
		const report = esFieldsApply([m], esDataFor(m, 'fields'), false);
		const own = Object.assign({}, esDataStore.fieldsFor[m.key], esDataObj((m.host._esOwnData || {}).fields));
		report.skipped.forEach(function (s) {
			if (s.reason !== 'no-such-field' || esDataHas(own, s.name)) esFieldWarn(m.key, s);
		});
		const touch = function (e) {
			if (!esDataFilling && e.target && e.target.name) m.touched[e.target.name.replace(/\[\]$/, '')] = true;
		};
		root.addEventListener('input', touch, true);
		root.addEventListener('change', touch, true);
	}

	function esFieldWarn(key, s) {
		if (s.reason === 'waiting' || s.reason === 'visitor-changed' || typeof console === 'undefined') return;
		console.warn('[Emblem Studio] field "' + s.name + '"' + (key ? ' in asset "' + key + '"' : '') + ' was not filled: ' + s.why);
	}

	function esDataOwn(slot, key, opts) {
		if (!opts.data && !opts.fields) return;
		const own = slot._esOwnData = slot._esOwnData || { data: {}, fields: {} };
		Object.assign(own.data, esDataObj(opts.data));
		Object.assign(own.fields, esDataObj(opts.fields));
		const m = esDataStore.mounted.filter(function (x) { return x.host === slot; })[0];
		if (m) { esDataPaint(m); esFieldsApply([m], esDataObj(opts.fields), false); }
		else if (slot._osRendered) esDataShare(slot, key);
	}

	function esDataShare(slot, key) {
		const own = slot._esOwnData;
		if (!own) return;
		const api = window.EmblemStudio;
		api.setData(own.data, { key: key });
		if (Object.keys(own.fields).length) api.fillFields(own.fields, { key: key });
	}

	function esDataApi(api) {
		api.setData = function (values, opts) {
			const key = opts && opts.key ? String(opts.key) : '';
			const into = key ? (esDataStore.dataFor[key] = esDataStore.dataFor[key] || {}) : esDataStore.data;
			Object.assign(into, esDataObj(values));
			esDataMounted(key).forEach(esDataPaint);
		};
		api.fillFields = function (values, opts) {
			const key = opts && opts.key ? String(opts.key) : '';
			const into = key ? (esDataStore.fieldsFor[key] = esDataStore.fieldsFor[key] || {}) : esDataStore.fields;
			Object.assign(into, esDataObj(values));
			const report = esFieldsApply(esDataMounted(key), esDataObj(values), !!(opts && opts.overwrite));
			report.skipped.forEach(function (s) { esFieldWarn(key, s); });
			return report;
		};
	}

	function mount(host) {
		const dataEl = host.querySelector('script.esf-data');
		if (!dataEl) return null;

		let payload;
		try {
			payload = JSON.parse(dataEl.textContent);
		} catch (e) {
			return null;
		}
		dataEl.remove();

		const useShadow = host.getAttribute('data-esf-shadow') === '1';

		if (useShadow) {
			const shadow = host.attachShadow({ mode: 'open' });

			const style = document.createElement('style');
			style.textContent = prepareCss(payload.css, true);
			shadow.appendChild(style);

			const tpl = document.createElement('template');
			tpl.innerHTML = payload.html || '';
			const given = esDataMount(host, tpl.content, payload.css);
			shadow.appendChild(tpl.content);
			esDataReady(given, shadow);
			esLiveMounted(shadow, payload.live);
			esPointerWatch(shadow);

			return shadow;
		}

		{
			const style = document.createElement('style');
			style.textContent = prepareCss(payload.css || '', false);
			host.appendChild(style);
		}
		const tpl = document.createElement('template');
		tpl.innerHTML = payload.html || '';
		const given = esDataMount(host, tpl.content, payload.css);
		host.appendChild(tpl.content);
		esDataReady(given, host);
		esLiveMounted(host, payload.live);
		esPointerWatch(host);
		return host;
	}

	const esLiveRoots = [];
	const esLiveAnswers = {};
	let esLiveTimer = null;

	function esLiveKey(el) {
		const field = (el.getAttribute('data-es-live') || '').trim().toLowerCase();
		const raw = (el.getAttribute('data-es-product') || '').trim();
		if (!/^\d+$/.test(raw) || parseInt(raw, 10) < 1) return null;
		const pid = String(parseInt(raw, 10));
		if (field.indexOf('coupon.') !== 0) return 'p:' + pid;
		const code = (el.getAttribute('data-es-coupon') || '').trim().toLowerCase();
		return code ? 'c:' + pid + ':' + code : null;
	}

	function esLiveName(el) {
		const field = (el.getAttribute('data-es-live') || '').trim().toLowerCase();
		const fmt = (el.getAttribute('data-es-format') || '').trim().toLowerCase();
		return fmt ? field + '@' + fmt : field;
	}

	function esFillLive(root, live) {
		if (!root || !root.querySelectorAll) return;
		const markers = root.querySelectorAll('[data-es-live]');
		if (!markers.length) return;
		const map = live || {};

		markers.forEach(function (el) {
			if (el.__esFallback === undefined) el.__esFallback = el.innerHTML;
			const key = esLiveKey(el);
			const name = esLiveName(el);
			const values = key && Object.prototype.hasOwnProperty.call(map, key) ? map[key] : null;
			const text = values && Object.prototype.hasOwnProperty.call(values, name) ? values[name] : null;
			const nested = el.parentElement && el.parentElement.closest('[data-es-live]');

			if (typeof text === 'string' && text !== '' && !nested) {
				el.textContent = text;
				el.setAttribute('data-es-live-state', 'ok');
			} else {
				if (el.getAttribute('data-es-live-state') === 'ok') el.innerHTML = el.__esFallback;
				el.setAttribute('data-es-live-state', 'fallback');
			}
		});

		root.querySelectorAll('[data-es-live-show]').forEach(function (el) {
			const scope = el.closest('[data-es-live-group]') || root;
			const inScope = scope.querySelectorAll('[data-es-live]');
			let ok = inScope.length > 0;
			inScope.forEach(function (m) { if (m.getAttribute('data-es-live-state') !== 'ok') ok = false; });
			const want = (el.getAttribute('data-es-live-show') || '').trim().toLowerCase();
			const show = want === 'fallback' ? !ok : ok;
			if (show) {
				if (el.getAttribute('data-es-live-hidden') === '1') {
					el.removeAttribute('hidden');
					el.style.removeProperty('display');
					el.removeAttribute('data-es-live-hidden');
				}
			} else {
				el.setAttribute('hidden', '');
				el.style.setProperty('display', 'none', 'important');
				el.setAttribute('data-es-live-hidden', '1');
			}
		});
	}

	function esLiveMapFor(root) {
		const map = {};
		const inline = root.__esLiveInline || {};
		root.querySelectorAll('[data-es-live]').forEach(function (el) {
			const key = esLiveKey(el);
			if (!key) return;
			const name = esLiveName(el);
			const id = key + '|' + name;
			const text = Object.prototype.hasOwnProperty.call(esLiveAnswers, id)
				? esLiveAnswers[id]
				: (inline[key] && inline[key][name]);
			if (typeof text === 'string' && text !== '') {
				if (!map[key]) map[key] = {};
				map[key][name] = text;
			}
		});
		return map;
	}

	function esLiveMounted(root, inline) {
		if (!root || !root.querySelector || !root.querySelector('[data-es-live]')) return;
		root.__esLiveInline = inline || {};
		esLiveRoots.push(root);
		esFillLive(root, esLiveMapFor(root));
		if (!esLiveTimer) esLiveTimer = setTimeout(esLiveAsk, 30);
	}

	function esLiveAsk() {
		esLiveTimer = null;
		const pairs = [];
		const seen = {};
		esLiveRoots.forEach(function (root) {
			root.querySelectorAll('[data-es-live]').forEach(function (el) {
				const key = esLiveKey(el);
				if (!key) return;
				const name = esLiveName(el);
				const id = key + '|' + name;
				if (seen[id] || Object.prototype.hasOwnProperty.call(esLiveAnswers, id)) return;
				seen[id] = true;
				pairs.push([key, name]);
			});
		});
		if (!pairs.length) return;

		fetch(ajax + (ajax.indexOf('?') === -1 ? '?' : '&') + 'action=es_live_values&m=' + encodeURIComponent(JSON.stringify(pairs)), { credentials: 'same-origin' })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (res) {
				if (!res || !res.ok) return;
				const live = res.live || {};
				pairs.forEach(function (p) {
					esLiveAnswers[p[0] + '|' + p[1]] = (live[p[0]] && live[p[0]][p[1]]) || '';
				});
				esLiveRoots.forEach(function (root) { esFillLive(root, esLiveMapFor(root)); });
			})
			.catch(function () { });
	}


	const ES_POINTER = { els: [], x: 0, y: 0, seen: false, type: '', down: null, sx: 0, sy: 0, last: Date.now(), frame: 0, bound: false };

	function esPointerWatch(root) {
		if (!root || !root.querySelectorAll) return;
		const found = root.querySelectorAll('[data-es-pointer]');
		if (!found.length) return;
		found.forEach(function (el) {
			if (ES_POINTER.els.indexOf(el) < 0) ES_POINTER.els.push(el);
		});
		if (!ES_POINTER.bound) {
			ES_POINTER.bound = true;
			const opts = { passive: true, capture: true };
			window.addEventListener('pointermove', esPointerMove, opts);
			window.addEventListener('pointerdown', esPointerDown, opts);
			window.addEventListener('pointerup', esPointerUp, opts);
			window.addEventListener('pointercancel', esPointerUp, opts);
			document.addEventListener('mouseout', function (e) {
				if (!e.relatedTarget) { ES_POINTER.seen = false; esPointerQueue(); }
			}, opts);
			['scroll', 'resize'].forEach(function (t) { window.addEventListener(t, esPointerQueue, opts); });
			['keydown', 'wheel', 'scroll', 'touchstart'].forEach(function (t) { window.addEventListener(t, esPointerWake, opts); });
			setInterval(esPointerIdle, 500);
		}
		esPointerQueue();
	}

	function esPointerWake() {
		ES_POINTER.last = Date.now();
		esPointerIdle();
	}

	function esPointerMove(e) {
		ES_POINTER.x = e.clientX;
		ES_POINTER.y = e.clientY;
		ES_POINTER.seen = true;
		ES_POINTER.type = e.pointerType || 'mouse';
		esPointerWake();
		esPointerQueue();
	}

	function esPointerDown(e) {
		esPointerMove(e);
		const path = e.composedPath ? e.composedPath() : [];
		ES_POINTER.down = null;
		for (let i = 0; i < ES_POINTER.els.length; i++) {
			if (path.indexOf(ES_POINTER.els[i]) >= 0) { ES_POINTER.down = ES_POINTER.els[i]; break; }
		}
		ES_POINTER.sx = e.clientX;
		ES_POINTER.sy = e.clientY;
		esPointerQueue();
	}

	function esPointerUp(e) {
		if (e.type === 'pointerup') esPointerMove(e);
		if (e.pointerType === 'touch' || e.type === 'pointercancel') ES_POINTER.seen = false;
		ES_POINTER.down = null;
		esPointerQueue();
	}

	function esPointerQueue() {
		if (!ES_POINTER.frame) ES_POINTER.frame = requestAnimationFrame(esPointerFrame);
	}

	function esPointerFlag(el, name, on) {
		if (on) { if (el.getAttribute(name) !== '1') el.setAttribute(name, '1'); }
		else if (el.hasAttribute(name)) el.removeAttribute(name);
	}

	function esPointerFrame() {
		ES_POINTER.frame = 0;
		const P = ES_POINTER;
		const r3 = function (n) { return String(Math.round(n * 1000) / 1000); };
		P.els = P.els.filter(function (el) {
			if (el.isConnected) { el.__esPointerShown = true; return true; }
			return !el.__esPointerShown;
		});
		P.els.forEach(function (el) {
			if (!el.isConnected) return;
			const r = el.getBoundingClientRect();
			if (!r.width || !r.height) return;
			const s = el.style;
			const down = P.down === el;
			esPointerFlag(el, 'data-es-pointer-down', down);
			if (!P.seen && !down) {
				['x', 'y', 'dx', 'dy', 'distance', 'angle', 'drag-x', 'drag-y'].forEach(function (k) { s.setProperty('--es-pointer-' + k, '0'); });
				s.setProperty('--es-pointer-fx', '0.5');
				s.setProperty('--es-pointer-fy', '0.5');
				esPointerFlag(el, 'data-es-pointer-over', false);
				return;
			}
			const x = P.x - (r.left + r.width / 2);
			const y = P.y - (r.top + r.height / 2);
			const d = Math.hypot(x, y);
			const reach = parseFloat(el.getAttribute('data-es-pointer-reach')) || Math.max(r.width, r.height);
			const k = d ? Math.min(1, d / reach) / d : 0;
			s.setProperty('--es-pointer-x', r3(x));
			s.setProperty('--es-pointer-y', r3(y));
			s.setProperty('--es-pointer-dx', r3(x * k));
			s.setProperty('--es-pointer-dy', r3(y * k));
			s.setProperty('--es-pointer-distance', r3(d));
			s.setProperty('--es-pointer-angle', r3(Math.atan2(y, x) * 180 / Math.PI));
			s.setProperty('--es-pointer-fx', r3(Math.min(1, Math.max(0, (P.x - r.left) / r.width))));
			s.setProperty('--es-pointer-fy', r3(Math.min(1, Math.max(0, (P.y - r.top) / r.height))));
			s.setProperty('--es-pointer-drag-x', down ? r3(P.x - P.sx) : '0');
			s.setProperty('--es-pointer-drag-y', down ? r3(P.y - P.sy) : '0');
			esPointerFlag(el, 'data-es-pointer-over', P.x >= r.left && P.x <= r.right && P.y >= r.top && P.y <= r.bottom);
			if (P.type && el.getAttribute('data-es-pointer-type') !== P.type) el.setAttribute('data-es-pointer-type', P.type);
		});
	}

	function esPointerIdle() {
		const quiet = Date.now() - ES_POINTER.last;
		ES_POINTER.els.forEach(function (el) {
			const after = parseFloat(el.getAttribute('data-es-pointer-idle-after'));
			esPointerFlag(el, 'data-es-pointer-idle', quiet >= (after > 0 ? after : 8) * 1000);
		});
	}

	function fireEvent(host, action) {
		if (IN_ADMIN_FRAME || (window.EmblemStudio && window.EmblemStudio.preview)) return;
		const formId = host.getAttribute('data-esf-id');
		if (!formId) return;
		const shell = host.getAttribute('data-esf-type') || 'inline';
		try {
			const body = new URLSearchParams();
			body.append('action', action);
			body.append('form_id', formId);
			body.append('post_id', postId);
			body.append('vid', esVisitorId());
			body.append('type', shell);
			appendSource(body);
			const recorded = fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true });
			if (action === 'es_view' && !body.get('vid')) {
				recorded.then(r => r.json()).then(j => esHoldReceipt(j.data.receipt)).catch(() => {});
			}
		} catch (e) { }
	}

	const CLICK_LABEL_MAX = 60;

	function isTrackableClickTarget(el) {
		if (!el || el.nodeType !== 1) return false;
		if (el.hasAttribute && el.hasAttribute('data-es-track')) return true;
		if (el.closest && el.closest('form')) return false;
		const tag = el.tagName;
		if (tag === 'A') return true;
		if (tag === 'BUTTON') return true;
		if (tag === 'INPUT') {
			const t = (el.getAttribute('type') || 'text').toLowerCase();
			return t === 'submit' || t === 'button' || t === 'reset';
		}
		if (el.getAttribute('role') === 'button') return true;
		return false;
	}

	function findClickable(path, stopAt) {
		for (let i = 0; i < path.length; i++) {
			const n = path[i];
			if (n === stopAt) return null;
			if (isTrackableClickTarget(n)) return n;
		}
		return null;
	}

	function clickLabel(el) {
		const explicit = el.getAttribute && el.getAttribute('data-es-track');
		if (explicit) return explicit.slice(0, CLICK_LABEL_MAX);
		const id = el.id;
		if (id) return ('#' + id).slice(0, CLICK_LABEL_MAX);
		const text = esDataLabel(el).replace(/\s+/g, ' ').trim();
		if (text) return text.slice(0, CLICK_LABEL_MAX);
		const tag = (el.tagName || '').toLowerCase();
		const cls = (el.className && typeof el.className === 'string') ? el.className.split(/\s+/)[0] : '';
		return (cls ? tag + '.' + cls : tag).slice(0, CLICK_LABEL_MAX);
	}

	function fireClickEvent(host, label) {
		if (IN_ADMIN_FRAME || (window.EmblemStudio && window.EmblemStudio.preview)) return;
		const formId = host && host.getAttribute('data-esf-id');
		if (!formId) return;
		if (host.getAttribute('data-esf-track-clicks') === '0') return;
		const shell = host.getAttribute('data-esf-type') || 'inline';
		try {
			const body = new URLSearchParams();
			body.append('action', 'es_click');
			body.append('form_id', formId);
			body.append('post_id', postId);
			body.append('vid', esVisitorId());
			body.append('type', shell);
			body.append('target', label || '');
			appendSource(body);
			if (navigator.sendBeacon) {
				const blob = new Blob([body.toString()], { type: 'application/x-www-form-urlencoded' });
				navigator.sendBeacon(ajax, blob);
			} else {
				fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true });
			}
		} catch (e) { }
	}

	function attachClickTracking(host, root) {
		if (!host || !root) return;
		if (host.getAttribute('data-esf-track-clicks') === '0') return;
		if (host._osClickHooked) return;
		host._osClickHooked = true;
		const stopAt = (root === host) ? host.parentNode : host;
		root.addEventListener('click', function (e) {
			const path = (typeof e.composedPath === 'function') ? e.composedPath() : [e.target];
			const el = findClickable(path, stopAt);
			if (!el) return;
			fireClickEvent(host, clickLabel(el));
		}, true);
	}

	const engagedHosts = new Set();

	function esVisibleStep(root) {
		if (!root || typeof root.querySelectorAll !== 'function') return '';
		const marked = root.querySelectorAll('[data-es-step]');
		let label = '';
		for (let i = 0; i < marked.length; i++) {
			const el = marked[i];
			if (!el.getClientRects || el.getClientRects().length === 0) continue;
			const v = String(el.getAttribute('data-es-step') || '').replace(/[\u0000-\u001f\u007f]+/g, ' ').trim();
			if (v) label = v;
		}
		return label.slice(0, 64).trim();
	}

	function sendEvent(host, action, step) {
		if (IN_ADMIN_FRAME || (window.EmblemStudio && window.EmblemStudio.preview)) return;
		const formId = host.getAttribute('data-esf-id');
		if (!formId) return;
		const shell = host.getAttribute('data-esf-type') || 'inline';
		try {
			const body = new URLSearchParams();
			body.append('action', action);
			body.append('form_id', formId);
			body.append('post_id', postId);
			body.append('vid', esVisitorId());
			body.append('type', shell);
			if (step) body.append('step', step);
			appendSource(body);
			if (navigator.sendBeacon) {
				const blob = new Blob([body.toString()], { type: 'application/x-www-form-urlencoded' });
				navigator.sendBeacon(ajax, blob);
			} else {
				fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true });
			}
		} catch (e) { }
	}

	function fireDropoffs() {
		engagedHosts.forEach(host => {
			if (host._osSubmitted || host._osDropoffFired) return;
			host._osDropoffFired = true;
			sendEvent(host, 'es_dropoff', esVisibleStep(host.shadowRoot || host) || host._esStep || '');
		});
	}

	window.addEventListener('pagehide', fireDropoffs);

	function readCookie(name) {
		const m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
		return m ? decodeURIComponent(m[1]) : '';
	}

	const ES_SRC_KEY = 'es_src';
	const esHost = window.EmblemStudio = window.EmblemStudio || {};
	const esConsentCheck = window.frameElement?.hasAttribute('data-es-consent-check');
	let esHostChoice = typeof esHost.analyticsConsent === 'boolean' ? esHost.analyticsConsent : undefined;
	let esWpEvent;
	let _esAnalyticsConsent;
	let _esNeedsFreshVisitorId = false;
	let _esVid = null;
	let _esReceipts = [];
	let _esSrcMemory = null;

	function esWordPressProvider(moove) {
		const config = window.consent_api;
		const type = window.wp_consent_type ?? window.wp_fallback_consent_type ?? config?.consent_type;
		const wait = [true, 1, '1'].includes(window.waitfor_consent_hook ?? config?.waitfor_consent_hook);
		const prefix = typeof config?.cookie_prefix === 'string' ? config.cookie_prefix : '';
		const api = typeof window.wp_has_consent === 'function';
		const configured = (type === 'optin' || type === 'optout' || wait) && (prefix || api);
		const legacy = prefix && config.consent_type === undefined && (!moove || esMoovePublishesToWordPress(moove));
		const active = Boolean(configured || legacy || esWpEvent);
		return {
			active,
			pending: active && wait && !window.wp_consent_type,
			cookie: prefix ? prefix + '_statistics' : '',
			type,
			api,
		};
	}

	function esWordPressChoice(provider) {
		try {
			const stored = provider.cookie ? readCookie(provider.cookie) : '';
			if (esWpEvent && esWpEvent.cookie === provider.cookie && esWpEvent.stored !== stored) {
				esWpEvent = { choice: stored, cookie: provider.cookie, stored };
			}
			if (esWpEvent) return esWpEvent.choice;
			if (provider.cookie) return stored;
			if (provider.type === 'optin' && provider.api) return window.wp_has_consent('statistics') === true ? 'allow' : 'deny';
		} catch (e) { }
		return '';
	}

	function esMoovePublishesToWordPress(moove) {
		return moove?.wp_consent_api === true || moove?.wp_consent_api === 'true';
	}

	function esMooveAnalyticsMapped(moove) {
		return moove.consent_signals?.analytics === 'thirdparty';
	}

	function esMooveVersion(value) {
		if (typeof value !== 'number' && typeof value !== 'string') return NaN;
		return /^\d+(?:\.\d+)?$/.test(String(value)) ? Number(value) : NaN;
	}

	function esMooveAllowsAnalytics(moove) {
		if (!esMooveAnalyticsMapped(moove)) return false;
		const nav = window.navigator;
		const dnt = String(nav?.doNotTrack || window.doNotTrack || nav?.msDoNotTrack || '').toLowerCase();
		if (nav?.globalPrivacyControl === true || dnt === '1' || dnt === 'yes') return false;
		try {
			const choice = JSON.parse(readCookie('moove_gdpr_popup'));
			const required = esMooveVersion(moove.gdpr_consent_version === undefined ? 1 : moove.gdpr_consent_version);
			const saved = esMooveVersion(choice?.version === undefined ? 1 : choice.version);
			return Number.isFinite(saved) && Number.isFinite(required) && saved >= required
				&& (choice?.thirdparty === 1 || choice?.thirdparty === '1');
		} catch (e) {
			return false;
		}
	}

	function esMooveDelayed(moove) {
		if (moove) return false;
		try {
			return Boolean(readCookie('moove_gdpr_popup') && document.querySelector('[id^="moove_gdpr"]'));
		} catch (e) { return false; }
	}

	let _esMooveWait = null;
	function esWaitForMoove() {
		if (_esMooveWait !== null) return;
		_esMooveWait = window.setInterval(function () {
			if (!window.moove_frontend_gdpr_scripts) return;
			window.clearInterval(_esMooveWait);
			_esMooveWait = null;
			esSyncAnalyticsConsent();
		}, 500);
	}

	function esSyncAnalyticsConsent() {
		if (esConsentCheck) return;
		if (document.readyState === 'loading') return;
		const moove = window.moove_frontend_gdpr_scripts;
		const wp = esWordPressProvider(moove);
		const needsWp = wp.active || esMoovePublishesToWordPress(moove);
		const wpChoice = needsWp ? esWordPressChoice(wp) : '';
		if (esMooveDelayed(moove) && esHostChoice !== false && wpChoice !== 'deny') {
			esWaitForMoove();
			return;
		}
		const providersAgree = esHostChoice !== false && (!moove || esMooveAllowsAnalytics(moove))
			&& (!needsWp || wpChoice === 'allow');
		const hasGrant = providersAgree && (esHostChoice === true || Boolean(moove) || wpChoice === 'allow');
		if (hasGrant && wpChoice === 'allow' && wp.pending && _esAnalyticsConsent === undefined) return;
		esApplyAnalyticsConsent(hasGrant && !wp.pending);
	}

	function esConsentNow() {
		esSyncAnalyticsConsent();
		return _esAnalyticsConsent === true;
	}

	function esWriteVisitorCookie(value) {
		try { document.cookie = 'esf_visitor=' + value + '; max-age=2592000; path=/; samesite=lax'; } catch (e) { }
	}

	function esApplyAnalyticsConsent(granted) {
		if (_esAnalyticsConsent === granted) return;
		_esAnalyticsConsent = granted;
		if (!granted) {
			_esNeedsFreshVisitorId = true;
			_esVid = null;
			try { document.cookie = 'esf_visitor=; max-age=0; path=/; samesite=lax'; } catch (e) { }
			_esReceipts = [];
			try { window.sessionStorage?.removeItem(ES_SRC_KEY); } catch (e) { }
			return;
		}
		esStoreSource();
		esLinkVisitor();
	}

	function esStoreSource() {
		if (!_esSrcMemory) return;
		try {
			if (_esSrcMemory.channel !== 'direct' || !window.sessionStorage.getItem(ES_SRC_KEY)) {
				window.sessionStorage.setItem(ES_SRC_KEY, JSON.stringify(_esSrcMemory));
			}
			_esSrcMemory = null;
		} catch (e) { }
	}

	function esHoldReceipt(receipt) {
		if (typeof receipt !== 'string' || !receipt) return;
		_esReceipts.push(receipt);
		esLinkVisitor();
	}

	function esLinkVisitor() {
		if (!_esReceipts.length || !esConsentNow()) return;
		const vid = esVisitorId();
		if (!vid) return;
		const body = new URLSearchParams();
		body.append('action', 'es_event_visitor');
		body.append('vid', vid);
		_esReceipts.splice(0, 20).forEach(function (r) { body.append('receipts[]', r); });
		fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
	}

	esHost.setAnalyticsConsent = function (granted) {
		if (typeof granted !== 'boolean') return;
		esHostChoice = granted;
		esSyncAnalyticsConsent();
	};

	document.addEventListener('wp_listen_for_consent_change', function (e) {
		const choice = e.detail?.statistics;
		if (choice !== 'allow' && choice !== 'deny') return;
		const { cookie } = esWordPressProvider(window.moove_frontend_gdpr_scripts);
		let stored;
		try { stored = cookie ? readCookie(cookie) : ''; } catch (e) { }
		esWpEvent = { choice, cookie, stored };
		esSyncAnalyticsConsent();
	});

	if (esConsentCheck) {
		esHost.getAnalyticsConsentConnection = function () {
			const moove = window.moove_frontend_gdpr_scripts;
			const wp = esWordPressProvider(moove).active;
			if (moove && !esMooveAnalyticsMapped(moove)) return 'moove-mapping';
			if (esMoovePublishesToWordPress(moove) && !wp) return 'moove-wordpress';
			if (moove || wp || typeof esHostChoice === 'boolean' || typeof esHost.analyticsConsent === 'boolean'
				|| esHost.analyticsConsentBridge === true) return 'ready';
			return 'missing';
		};
		return;
	}

	document.addEventListener('wp_consent_type_defined', esSyncAnalyticsConsent);
	document.addEventListener('DOMContentLoaded', esSyncAnalyticsConsent, { once: true });
	window.addEventListener('pageshow', esSyncAnalyticsConsent);
	window.cookieStore?.addEventListener('change', function (e) {
		const { cookie } = esWordPressProvider(window.moove_frontend_gdpr_scripts);
		if ([...e.changed, ...e.deleted].some(({ name }) => name === 'moove_gdpr_popup' || name === cookie)) {
			esSyncAnalyticsConsent();
		}
	});

	const saveControls = '.moove-gdpr-infobar-allow-all, .moove-gdpr-infobar-reject-btn, .moove-gdpr-infobar-close-btn, '
		+ '.moove-gdpr-modal-allow-all, .moove-gdpr-modal-reject-all, .moove-gdpr-modal-save-settings, '
		+ '.gdpr_cookie_settings_shortcode_content .gdpr-shr-save-settings, '
		+ '[href*="#gdpr-accept-cookies"], [href*="#gdpr-reject-cookies"]';
	const onMooveSave = function (e) {
		if (window.moove_frontend_gdpr_scripts && e.target?.closest?.(saveControls)) {
			window.setTimeout(esSyncAnalyticsConsent, 0);
		}
	};
	window.addEventListener('click', onMooveSave, true);
	window.addEventListener('tap', onMooveSave, true);
	esSyncAnalyticsConsent();

	function esVisitorId() {
		if (!esConsentNow()) return '';
		if (_esVid !== null) return _esVid;
		let v = readCookie('esf_visitor');
		if (_esNeedsFreshVisitorId || !v || v.length < 16) {
			v = (window.crypto && crypto.randomUUID)
				? crypto.randomUUID()
				: (Date.now().toString(36) + Math.random().toString(36).slice(2, 12));
			esWriteVisitorCookie(v);
			if (readCookie('esf_visitor') !== v) v = '';
		}
		if (v) _esNeedsFreshVisitorId = false;
		_esVid = v;
		return v;
	}

	var ES_SRC_TAGS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'ref'];
	var ES_SRC_CLICKS = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'ttclid', 'li_fat_id'];

	function esSourceChannel(s) {
		var m = String(s.utm_medium || '').toLowerCase();
		var src = String(s.utm_source || '').toLowerCase();
		var r = String(s.referrer || '').toLowerCase();
		var on = function (list) { return list.some(function (d) { return r === d || r.slice(-(d.length + 1)) === '.' + d; }); };
		if (s.click || /^(cpc|ppc|paid|paidsearch|paid_search|paid_social|paidsocial|display|cpm|cpv|banner)$/.test(m)) return 'paid';
		if (/e-?mail|newsletter|^mail/.test(m) || /e-?mail|newsletter/.test(src)) return 'email';
		if (m === 'social' || on(['facebook.com', 'fb.com', 'instagram.com', 'twitter.com', 'x.com', 't.co', 'linkedin.com', 'lnkd.in', 'pinterest.com', 'tiktok.com', 'youtube.com', 'reddit.com', 'threads.net', 'bsky.app'])) return 'social';
		if (on(['chatgpt.com', 'chat.openai.com', 'claude.ai', 'perplexity.ai', 'gemini.google.com', 'copilot.microsoft.com', 'you.com'])) return 'ai';
		if (/(^|\.)google\.[a-z.]+$/.test(r) || on(['bing.com', 'duckduckgo.com', 'yahoo.com', 'ecosia.org', 'search.brave.com', 'baidu.com', 'yandex.ru', 'yandex.com'])) return 'search';
		if (ES_SRC_TAGS.some(function (k) { return s[k]; })) return 'campaign';
		if (r) return 'referral';
		return 'direct';
	}

	function esSourceRead() {
		if (_esSrcMemory) return _esSrcMemory;
		if (!esConsentNow()) return null;
		try { return JSON.parse(sessionStorage.getItem(ES_SRC_KEY) || 'null'); } catch (e) { return null; }
	}

	function esSourceCapture() {
		if (IN_ADMIN_FRAME || (window.EmblemStudio && window.EmblemStudio.preview)) return;
		try {
			var q = new URLSearchParams(location.search);
			var s = {};
			ES_SRC_TAGS.forEach(function (k) { var v = q.get(k); if (v) s[k] = v.slice(0, 100); });
			if (!s.ref && q.get('from')) s.ref = q.get('from').slice(0, 100);
			for (var i = 0; i < ES_SRC_CLICKS.length; i++) { if (q.get(ES_SRC_CLICKS[i])) { s.click = ES_SRC_CLICKS[i]; break; } }
			var host = '';
			try { host = document.referrer ? new URL(document.referrer).hostname.toLowerCase() : ''; } catch (e) { host = ''; }
			var self = location.hostname.toLowerCase().replace(/^www\./, '');
			if (host && host.replace(/^www\./, '') !== self) s.referrer = host.slice(0, 100);
			var stored = esSourceRead();
			var fresh = Object.keys(s).length > 0;
			if (!fresh && stored) return;
			s.landing = String(location.pathname || '/').slice(0, 100);
			s.channel = esSourceChannel(s);
			if (esConsentNow()) sessionStorage.setItem(ES_SRC_KEY, JSON.stringify(s));
			else _esSrcMemory = s;
		} catch (e) { }
	}

	function esSource() {
		return esSourceRead() || { channel: 'direct' };
	}

	function esSourceMatches(rule, src) {
		if ((rule.channels || []).indexOf(src.channel) !== -1) return true;
		return (rule.tags || []).some(function (t) {
			var have = String(src[t.key] || '').toLowerCase();
			var want = String(t.value || '').toLowerCase();
			if (!have || !want) return false;
			if (t.op === 'contains') return have.indexOf(want) !== -1;
			if (t.op === 'starts_with') return have.indexOf(want) === 0;
			return have === want;
		});
	}

	function esSourceAllows(boot) {
		var rule;
		try { rule = JSON.parse((boot && boot.getAttribute('data-esf-source-rule')) || 'null'); } catch (e) { return true; }
		if (!rule || (rule.mode !== 'only' && rule.mode !== 'except')) return true;
		var hit = esSourceMatches(rule, esSource());
		return rule.mode === 'only' ? hit : !hit;
	}
	esSourceCapture();

	function appendSource(body) {
		try { body.append('src', esSource().channel || 'direct'); } catch (e) { }
	}

	function markSubscribed(host) {
		const daysAttr = host.getAttribute('data-esf-conn-days');
		const formId = host.getAttribute('data-esf-id');
		if (daysAttr === null || !formId) return;
		const days = parseInt(daysAttr, 10) || 0;
		const now = Math.floor(Date.now() / 1000);
		const exp = days === 0 ? 0 : now + days * 86400;
		const map = {};
		readCookie('esf_sub').split(',').forEach(p => {
			const b = p.split(':');
			if (b.length === 2 && +b[0] > 0) map[b[0]] = parseInt(b[1], 10) || 0;
		});
		map[formId] = exp;
		const parts = [];
		let maxAge = 86400;
		Object.keys(map).forEach(id => {
			const e = map[id];
			if (e !== 0 && e <= now) return;
			parts.push(id + ':' + e);
			const age = e === 0 ? 3650 * 86400 : (e - now);
			if (age > maxAge) maxAge = age;
		});
		document.cookie = 'esf_sub=' + parts.join(',') + '; max-age=' + maxAge + '; path=/; samesite=lax';
		hideConnectedOnPage(host);
	}

	function hideConnectedOnPage(host) {
		const sup = host.getAttribute('data-esf-conn-suppress');
		if (!sup) return;
		sup.split(',').map(s => s.trim()).filter(Boolean).forEach(id => {
			document.querySelectorAll('[data-esf-id="' + id + '"]').forEach(el => {
				const wrap = el.closest && el.closest('.esf-popup-overlay, .esf-ribbon, .esf-slide-in');
				(wrap || el).style.display = 'none';
				el.setAttribute('data-esf-conn-silenced', '1');
				document.querySelectorAll(
					'.esf-popup-auto-bootstrap[data-esf-id="' + id + '"],' +
					'.esf-ribbon-bootstrap[data-esf-id="' + id + '"],' +
					'.esf-slide-in-bootstrap[data-esf-id="' + id + '"]'
				).forEach(b => b.setAttribute('data-esf-conn-silenced', '1'));
			});
		});
	}

	function isConnSilenced(boot) {
		return !!boot && boot.getAttribute('data-esf-conn-silenced') === '1';
	}

	function showSubscribedState(shadow) {
		const el = shadow.querySelector('[data-esf-subscribed], [data-osf-subscribed]');
		if (!el) return false;
		const form = shadow.querySelector('form');
		if (form) form.style.display = 'none';
		el.hidden = false;
		if (el.style && el.style.display === 'none') el.style.display = '';
		return true;
	}

	function attachEngagementTracking(host, form) {
		if (!host || !form) return;
		if (host._osEngageHooked) return;
		host._osEngageHooked = true;
		function onFirstInput(e) {
			const t = e.target;
			if (t && t.name === 'esf_hp') return;
			if (esDataFilling) return;
			form.removeEventListener('input', onFirstInput, true);
			form.removeEventListener('change', onFirstInput, true);
			host._osEngaged = true;
			engagedHosts.add(host);
			sendEvent(host, 'es_engage');
		}
		form.addEventListener('input', onFirstInput, true);
		form.addEventListener('change', onFirstInput, true);
		function rememberStep() {
			setTimeout(function () {
				const s = esVisibleStep(host.shadowRoot || host);
				if (s) host._esStep = s;
			}, 0);
		}
		form.addEventListener('click', rememberStep, true);
		form.addEventListener('change', rememberStep, true);
	}

	function observeViewport(host) {
		if (!('IntersectionObserver' in window)) {
			fireEvent(host, 'es_view');
			return;
		}
		let fired = false;
		const obs = new IntersectionObserver((entries) => {
			entries.forEach(entry => {
				if (!fired && entry.isIntersecting && entry.intersectionRatio >= 0.1) {
					fired = true;
					fireEvent(host, 'es_view');
					obs.disconnect();
				}
			});
		}, { threshold: [0.1] });
		obs.observe(host);
	}

	function injectHoneypot(form) {
		if (form._esHoneypotInjected) return;
		form._esHoneypotInjected = true;
		const wrap = document.createElement('div');
		wrap.style.cssText = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;border:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap;';
		wrap.setAttribute('aria-hidden', 'true');
		const input = document.createElement('input');
		input.type = 'text';
		input.name = 'esf_hp';
		input.tabIndex = -1;
		input.autocomplete = 'off';
		wrap.appendChild(input);
		form._esHoneypot = input;
		form.addEventListener('focusin', function () { requestStamp(form); }, { capture: true, once: true });
		(form.parentNode || form).insertBefore(wrap, form.nextSibling);
	}

	const STAMP_WAIT_MS = 1500;
	function requestStamp(form) {
		if (form._esStampP) return form._esStampP;
		const root = form.getRootNode && form.getRootNode();
		const host = (form.closest && form.closest('.esf-host[data-esf-id]')) || (root && root.host);
		const formId = host && host.getAttribute('data-esf-id');
		if (!formId) return Promise.resolve('');
		const body = new FormData();
		body.append('action', 'es_stamp');
		body.append('form_id', formId);
		const p = fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (j) { return (j && j.data && j.data.stamp) || ''; })
			.catch(function () { return ''; });
		form._esStampP = p;
		p.then(function (stamp) { if (!stamp && form._esStampP === p) form._esStampP = null; });
		return p;
	}
	function stampForSubmit(form) {
		const p = requestStamp(form);
		form._esStampP = null;
		return Promise.race([p, new Promise(function (r) { setTimeout(function () { r(''); }, STAMP_WAIT_MS); })]);
	}

	function hasInlineThankYou(shadow) {
		return !!shadow.querySelector('[data-esf-thankyou], [data-esf-success], [data-osf-thankyou], [data-osf-success]');
	}

	function showInlineThankYou(shadow) {
		const el = shadow.querySelector('[data-esf-thankyou], [data-esf-success], [data-osf-thankyou], [data-osf-success]');
		const form = shadow.querySelector('form');
		const undo = [];
		const snap = function (n) {
			undo.push({ n: n, hidden: n.hidden, attr: n.hasAttribute('hidden'), display: n.style ? n.style.display : '' });
		};
		if (el) {
			snap(el);
			el.hidden = false;
			el.removeAttribute('hidden');
			el.style.display = '';
		}
		if (!form) { shadow._esThankYouUndo = undo; return; }
		if (el && form.contains(el)) {
			Array.prototype.forEach.call(form.children, function (child) {
				if (!child.contains(el)) { snap(child); child.style.display = 'none'; }
			});
			let n = el;
			while (n && n !== form) {
				snap(n);
				n.hidden = false;
				if (n.style && n.style.display === 'none') n.style.display = '';
				n = n.parentElement;
			}
		} else {
			snap(form);
			form.style.display = 'none';
		}
		shadow._esThankYouUndo = undo;
	}

	function leadRequest(data, init) {
		let size = 0;
		try {
			const enc = new TextEncoder();
			data.forEach(function (v, k) { size += 64 + enc.encode(String(k)).length + enc.encode(typeof v === 'string' ? v : '').length; });
		} catch (e) { size = Infinity; }
		return size < 60000 ? Object.assign({}, init, { keepalive: true }) : init;
	}

	function undoInlineThankYou(shadow) {
		const undo = shadow._esThankYouUndo;
		if (!undo) return;
		for (let i = undo.length - 1; i >= 0; i--) {
			const r = undo[i];
			if (r.attr) r.n.setAttribute('hidden', ''); else r.n.removeAttribute('hidden');
			r.n.hidden = r.hidden;
			if (r.n.style) r.n.style.display = r.display;
		}
		shadow._esThankYouUndo = null;
	}

	function esErrorColor(el) {
		try {
			const m = getComputedStyle(el.parentNode).color.match(/^rgba?\((\d+)[, ]+(\d+)[, ]+(\d+)/);
			const light = m && (m[1] * 0.299 + m[2] * 0.587 + m[3] * 0.114) > 150;
			el.style.setProperty('--es-error-color', light ? '#ffb4a9' : '#b32d2e');
		} catch (e) { }
	}

	function showInlineError(form, message) {
		let err = form.querySelector('.esf-error');
		if (!err) {
			err = document.createElement('div');
			err.className = 'esf-error';
			err.setAttribute('role', 'alert');
			form.appendChild(err);
		}
		esErrorColor(err);
		err.textContent = message;
	}

	function clearInlineError(form) {
		const err = form.querySelector('.esf-error');
		if (err) err.textContent = '';
	}

	const EMAIL_SHAPE = /^[^\s@]+@[^\s@.]+(?:\.[^\s@.]+)*\.[A-Za-z](?:[A-Za-z0-9-]*[A-Za-z0-9])$/;

	function findBadEmailInput(form) {
		const input = form.querySelector('input[name="email"], input[name="your-email"], input[name="email_address"], input[name="user_email"], input[name="e-mail"], input[type="email"]');
		if (!input) return null;
		return EMAIL_SHAPE.test(String(input.value || '').trim()) ? null : input;
	}

	function findUnfilledRequired(form) {
		const controls = form.querySelectorAll('input[required], select[required], textarea[required]');
		for (let i = 0; i < controls.length; i++) {
			const el = controls[i];
			if (el.disabled) continue;
			const type = String(el.type || '').toLowerCase();

			if (type === 'email' || el.name === 'email') continue;

			if (type === 'checkbox') {
				if (el.checked) continue;
				return { el: el, message: 'Please tick the box to continue.' };
			}

			if (type === 'radio') {
				if (!el.name) continue;
				const group = form.querySelectorAll('input[type="radio"][name="' + escapeAttrValue(el.name) + '"]');
				let checked = false;
				group.forEach(function (r) { if (r.checked) checked = true; });
				if (checked) continue;
				return { el: el, message: 'Please choose an option to continue.' };
			}

			if (String(el.value || '').trim() === '') {
				return { el: el, message: 'Please fill in every required field.' };
			}
		}
		return null;
	}

	function escapeAttrValue(value) {
		const BACKSLASH = String.fromCharCode(92);
		return String(value).split(BACKSLASH).join(BACKSLASH + BACKSLASH).split('"').join(BACKSLASH + '"');
	}

	function sendMultiValueNamesAsLists(form, data) {
		const counts = {};
		form.querySelectorAll('input[type="checkbox"]:checked').forEach(function (el) {
			const name = el.getAttribute('name');
			if (!name || name.slice(-2) === '[]') return;
			counts[name] = (counts[name] || 0) + 1;
		});
		const names = Object.keys(counts).filter(function (name) { return counts[name] >= 2; });

		form.querySelectorAll('select[multiple]').forEach(function (el) {
			const name = el.getAttribute('name');
			if (!name || name.slice(-2) === '[]' || names.indexOf(name) !== -1) return;
			let selected = 0;
			for (let i = 0; i < el.options.length; i++) if (el.options[i].selected) selected++;
			if (selected >= 2) names.push(name);
		});

		names.forEach(function (name) {
			const values = data.getAll(name);
			data.delete(name);
			values.forEach(function (value) { data.append(name + '[]', value); });
		});
	}

	function setSubmittingState(form, isSubmitting) {
		const btn = form.querySelector('button[type="submit"], input[type="submit"]');
		if (btn) btn.disabled = isSubmitting;
		form.classList.toggle('esf-submitting', isSubmitting);
		form._esBusy = isSubmitting;
	}

	const ES_PHONE_NAMES = ['phone', 'tel', 'phone_number', 'mobile', 'contact_number'];
	const ES_PHONE_CODE_NAME = /^(phone[_-]?)?(country[_-]?code|dial[_-]?code|calling[_-]?code|country[_-]?prefix)$|^phone[_-]?(country|prefix)$/i;
	let esVisitorCountry = '';
	let esPhonePromise = null;

	function esPhoneLib() {
		if (window.EmblemStudioPhone) return Promise.resolve(window.EmblemStudioPhone);
		if (esPhonePromise) return esPhonePromise;
		esPhonePromise = new Promise(function (resolve) {
			const s = document.createElement('script');
			const src = window.EmblemStudio && window.EmblemStudio.phoneJs;
			if (!src) { resolve(null); return; }
			s.src = src;
			s.async = true;
			s.onload = function () { resolve(window.EmblemStudioPhone || null); };
			s.onerror = function () { esPhonePromise = null; resolve(null); };
			(document.head || document.documentElement).appendChild(s);
		});
		return esPhonePromise;
	}

	function esIsPhoneField(el) {
		if (!el || el.tagName !== 'INPUT' || el.disabled) return false;
		if (String(el.getAttribute('data-es-phone-check') || '').toLowerCase() === 'off') return false;
		const max = parseInt(el.getAttribute('maxlength'), 10);
		if (max > 0 && max < 7) return false;
		const name = String(el.name || '').replace(/\[\]$/, '').toLowerCase();
		if (ES_PHONE_NAMES.indexOf(name) !== -1) return true;
		if (String(el.type || '').toLowerCase() !== 'tel') return false;
		const auto = String(el.getAttribute('autocomplete') || '').toLowerCase();
		return /(^|\s)tel(-national)?$/.test(auto) || /phone|mobile/.test(name);
	}

	function esPhoneInputs(form) {
		return Array.prototype.filter.call(form.querySelectorAll('input'), esIsPhoneField);
	}

	function esPrefillCode(form) {
		const lib = window.EmblemStudioPhone;
		const input = esPhoneInputs(form)[0];
		const country = input ? String(esPhoneCountry(input, null)).toUpperCase() : '';
		if (!lib || !country) return;
		const dial = lib.check('0', [country]).code;
		Array.prototype.forEach.call(form.querySelectorAll('select'), function (el) {
			if (!ES_PHONE_CODE_NAME.test(String(el.name || '')) || el.multiple || el.selectedIndex > 0) return;
			const opts = Array.prototype.slice.call(el.options);
			if (opts.some(function (o) { return o.defaultSelected; })) return;
			const find = function (v) { return opts.filter(function (o) { return v && o.value.trim().toUpperCase().replace(/^(?=\d)/, '+') === v; })[0]; };
			const hit = find(country) || find(dial);
			if (hit) el.value = hit.value;
		});
	}

	function esPhoneCodeField(form) {
		const els = form.querySelectorAll('select, input');
		for (let i = 0; i < els.length; i++) {
			const el = els[i];
			if (el.disabled || !ES_PHONE_CODE_NAME.test(String(el.name || ''))) continue;
			const v = String(el.value || '').trim();
			if (/^\+?\d{1,4}$/.test(v)) return { dial: v.replace('+', '') };
			if (/^[A-Za-z]{2}$/.test(v)) return { country: v.toUpperCase() };
		}
		return null;
	}

	function esPhoneCountry(input, code) {
		const own = input.getAttribute('data-es-country') || (input.form && input.form.getAttribute('data-es-country'));
		if (own) return own;
		if (code && code.country) return code.country;
		if (esVisitorCountry) return esVisitorCountry;
		try {
			const langs = navigator.languages || [navigator.language];
			for (let i = 0; i < langs.length; i++) {
				const region = new Intl.Locale(langs[i]).maximize().region;
				if (region) return region;
			}
		} catch (e) { }
		return '';
	}

	function esCheckPhone(input) {
		const lib = window.EmblemStudioPhone;
		let raw = String(input.value || '').trim();
		if (!lib || raw === '') return null;
		const plus = raw.charAt(0) === '+' || raw.slice(0, 2) === '00';
		const code = esPhoneCodeField(input.form || input.closest('form'));
		if (!plus && code && code.dial) raw = '+' + code.dial + ' ' + raw;
		const r = lib.check(raw, [esPhoneCountry(input, code)]);
		if (!r.problem) return { e164: r.e164 };
		if (r.problem === 'no_code') return { message: 'Please start the number with + and your country code.' };
		if (!plus && !code && raw.replace(/\D/g, '').length >= 6) {
			return { message: 'Please check this phone number. If it is from another country, start with + and the country code.' };
		}
		return { message: 'Please check this phone number.' };
	}

	function esIsRow(el) {
		try {
			const s = getComputedStyle(el);
			if (s.display.indexOf('flex') !== -1) return s.flexDirection.indexOf('column') !== 0;
			if (s.display.indexOf('grid') === -1) return false;
			return s.gridAutoFlow.indexOf('column') !== -1
				|| s.gridTemplateColumns.replace(/\[[^\]]*\]/g, ' ').trim().split(/\s+/).length > 1;
		} catch (e) { return false; }
	}

	function esShowPhoneError(form, input, message) {
		input.setAttribute('aria-invalid', 'true');
		const parent = input.parentNode;
		const inRow = esIsRow(parent);
		const anchor = inRow ? parent : input;
		const useForm = inRow && (parent === form || !!parent.querySelector('button, input[type="submit"]') || esIsRow(parent.parentNode));
		if (input._esPhoneErr && input._esPhoneErr !== (useForm ? 'form' : 'field')) esClearPhoneError(form, input);
		input.setAttribute('aria-invalid', 'true');
		if (useForm) {
			showInlineError(form, message);
			input._esPhoneErr = 'form';
			input._esPhoneMsg = message;
			return;
		}
		let el = input._esPhoneErrEl;
		if (!el) {
			el = document.createElement('div');
			el.className = 'esf-field-error';
			el.setAttribute('role', 'alert');
			anchor.insertAdjacentElement('afterend', el);
			esErrorColor(el);
			input._esPhoneErrEl = el;
		}
		el.textContent = message;
		input._esPhoneErr = 'field';
	}

	function esClearPhoneError(form, input) {
		if (!input._esPhoneErr) return;
		input.removeAttribute('aria-invalid');
		if (input._esPhoneErr === 'form') {
			const err = form.querySelector('.esf-error');
			if (err && err.textContent === input._esPhoneMsg) clearInlineError(form);
		}
		if (input._esPhoneErrEl) { input._esPhoneErrEl.remove(); input._esPhoneErrEl = null; }
		input._esPhoneErr = null;
		input._esPhoneMsg = null;
	}

	function esWatchPhones(form) {
		if (form._esPhonesWatched) return;
		if (!esPhoneInputs(form).length) return;
		form._esPhonesWatched = true;
		esPhoneLib().then(function () { esPrefillCode(form); });
		const onLeave = function (e) {
			const input = e.target;
			if (!esIsPhoneField(input)) return;
			esPhoneLib().then(function () {
				const r = esCheckPhone(input);
				if (r && r.message) esShowPhoneError(form, input, r.message);
				else esClearPhoneError(form, input);
			});
		};
		const onType = function (e) {
			const t = e.target;
			if (!t) return;
			const inputs = t._esPhoneErr ? [t] : ES_PHONE_CODE_NAME.test(String(t.name || '')) ? esPhoneInputs(form) : [];
			inputs.forEach(function (input) {
				if (!input._esPhoneErr) return;
				const r = esCheckPhone(input);
				if (!r || !r.message) esClearPhoneError(form, input);
			});
		};
		form.addEventListener('focusout', onLeave, true);
		form.addEventListener('input', onType, true);
	}

	async function esPhonesForSubmit(form) {
		const inputs = esPhoneInputs(form);
		if (!inputs.length) return { fixed: [] };
		if (!window.EmblemStudioPhone) {
			await Promise.race([esPhoneLib(), new Promise(function (r) { setTimeout(r, 1500); })]);
		}
		const fixed = [];
		for (let i = 0; i < inputs.length; i++) {
			const r = esCheckPhone(inputs[i]);
			if (r && r.message) return { el: inputs[i], message: r.message };
			if (r && r.e164 && inputs[i].name) fixed.push({ el: inputs[i], e164: r.e164 });
		}
		return { fixed: fixed };
	}

	function esApplyPhones(form, data, fixed) {
		if (!fixed.length) return;
		const byEl = new Map(fixed.map(function (f) { return [f.el, f.e164]; }));
		const names = {};
		fixed.forEach(function (f) { names[f.el.name] = true; });
		Object.keys(names).forEach(function (name) {
			const same = Array.prototype.filter.call(form.querySelectorAll('input, select, textarea'), function (el) {
				return el.name === name && !el.disabled;
			});
			data.delete(name);
			same.forEach(function (el) {
				const t = String(el.type || '').toLowerCase();
				if ((t === 'checkbox' || t === 'radio') && !el.checked) return;
				data.append(name, byEl.has(el) ? byEl.get(el) : el.value);
			});
		});
	}

	async function handleSubmit(host, shadow, form, e) {
		e.preventDefault();
		if (form._esBusy) return;

		if (window.EmblemStudio && window.EmblemStudio.preview && !window.EmblemStudio.previewSend) {
			const mode = host.getAttribute('data-esf-success-mode') || 'inline_state';
			setSubmittingState(form, true);
			setTimeout(function () {
				setSubmittingState(form, false);
				if (mode === 'redirect') {
					alert('(Preview) Would redirect to the configured URL.');
				} else {
					showInlineThankYou(shadow);
				}
			}, SUBMIT_BEAT_MS);
			return;
		}
		const missing = findUnfilledRequired(form);
		if (missing) {
			showInlineError(form, missing.message);
			try { missing.el.focus(); } catch (err) { }
			return;
		}
		let phones;
		form._esBusy = true;
		try { phones = await esPhonesForSubmit(form); } finally { form._esBusy = false; }
		if (phones.el) {
			clearInlineError(form);
			esShowPhoneError(form, phones.el, phones.message);
			try { phones.el.focus(); } catch (err) { }
			return;
		}
		const badEmail = findBadEmailInput(form);
		if (badEmail) {
			showInlineError(form, 'Please enter a valid email address.');
			try { badEmail.focus(); } catch (err) { }
			return;
		}
		clearInlineError(form);

		const formId = host.getAttribute('data-esf-id');
		if (!formId) return;

		setSubmittingState(form, true);

		const data = new FormData(form);
		esApplyPhones(form, data, phones.fixed);
		sendMultiValueNamesAsLists(form, data);
		data.append('action', 'es_submit');
		data.append('form_id', formId);

		if (form._esHoneypot) data.append('esf_hp', form._esHoneypot.value);
		const stampP = stampForSubmit(form);
		data.append('post_id', postId);
		data.append('vid', esVisitorId());

		const shell = host.getAttribute('data-esf-type') || 'inline';
		data.append('type', shell);
		try { data.append('es_source', JSON.stringify(esSource())); } catch (e) { }

		if (window.EmblemStudio && window.EmblemStudio.preview) data.append('es_preview', '1');

		const successMode = host.getAttribute('data-esf-success-mode') || 'inline_state';
		const optimistic = successMode === 'inline_state' && hasInlineThankYou(shadow);
		let revealed = false;
		let revealTimer = null;
		const abandonReveal = function () {
			if (revealTimer) { clearTimeout(revealTimer); revealTimer = null; }
			if (revealed) { undoInlineThankYou(shadow); revealed = false; }
		};

		try { await enrichWithGeo(data); } catch (e) { }
		const stamp = await stampP;
		if (stamp) data.append('es_stamp', stamp);

		const sent = fetch(ajax, leadRequest(data, { method: 'POST', body: data, credentials: 'same-origin' }));
		if (optimistic) {
			revealTimer = setTimeout(function () {
				revealTimer = null;
				revealed = true;
				showInlineThankYou(shadow);
			}, SUBMIT_BEAT_MS);
		}
		sent
			.then(r => r.json().then(j => ({ ok: r.ok, status: r.status, json: j })))
			.then(({ ok, json }) => {
				if (!ok || !json || !json.success) {
					const msg = (json && json.data && json.data.message) || 'Something went wrong. Please try again.';
					abandonReveal();
					showInlineError(form, msg);
					setSubmittingState(form, false);
					return;
				}
				host._osSubmitted = true;
				markSubscribed(host);
				const d = json.data || {};
				if (!data.get('vid')) esHoldReceipt(d.event_receipt);
				if (d.mode === 'redirect' && d.redirect_url) {
					let target = null;
					try { target = new URL(String(d.redirect_url), window.location.href); } catch (e) { target = null; }
					if (target && (target.protocol === 'http:' || target.protocol === 'https:')) {
						window.location.assign(target.href);
						return;
					}
				}
				if (!optimistic) showInlineThankYou(shadow);
			})
			.catch(() => {
				abandonReveal();
				showInlineError(form, 'Network error. Please try again.');
				setSubmittingState(form, false);
			});
	}

	function applyPreviewFormMode(form) {
		if (!(window.EmblemStudio && window.EmblemStudio.preview)) return;
		const es = window.EmblemStudio;
		form.noValidate = !(es.previewValidate || es.previewSend);
	}

	function persistVariantCookies() {
		const els = document.querySelectorAll('[data-esf-id][data-esf-variant]');
		const seen = {};
		els.forEach(el => {
			const formId = el.getAttribute('data-esf-id');
			const slot = (el.getAttribute('data-esf-variant') || '').toUpperCase();
			if (!formId || (slot !== 'A' && slot !== 'B')) return;
			const key = 'esf_ab_' + formId;
			if (seen[key]) return;
			seen[key] = 1;
			const current = (document.cookie.match(new RegExp('(?:^|; )' + key + '=([^;]*)')) || [])[1];
			if (current && current.toUpperCase() === slot) return;
			document.cookie = key + '=' + slot + '; max-age=2592000; path=/; samesite=lax';
		});
	}

	function isTemplateHostSubscribed(templateSelector) {
		const tpl = document.querySelector(templateSelector);
		const host = tpl && tpl.content && tpl.content.querySelector('.esf-host');
		return !!(host && host.getAttribute('data-esf-subscribed') === '1');
	}

	function esDevice() {
		const ua = String(navigator.userAgent || '').toLowerCase();
		const has = function (s) { return ua.indexOf(s) !== -1; };
		const touchMac = has('macintosh') && (navigator.maxTouchPoints || 0) > 1;
		if (has('ipad') || has('tablet') || touchMac || (has('android') && !has('mobile'))) return 'tablet';
		if (has('mobi') || has('iphone') || has('ipod') || has('android')) return 'mobile';
		return 'desktop';
	}

	function esApplyDevices() {
		const device = esDevice();
		document.querySelectorAll('[data-esf-devices]').forEach(function (el) {
			const list = String(el.getAttribute('data-esf-devices') || '').split(',');
			if (list.indexOf(device) === -1) el.remove();
		});
	}

	function init() {
		persistVariantCookies();
		esApplyDevices();

		document.querySelectorAll('.esf-host[data-esf-id]:not(.esf-popup-host)').forEach(host => {
			if (host._osMounted || host.shadowRoot) return;
			host._osMounted = true;
			const shadow = mount(host);
			if (!shadow) return;

			if (host.getAttribute('data-esf-subscribed') === '1') {
				showSubscribedState(shadow);
				return;
			}

			fireEvent(host, 'es_page_view');
			observeViewport(host);
			fetchGeo();
			attachClickTracking(host, shadow);

			const form = shadow.querySelector('form');
			if (!form) return;
			injectHoneypot(form);
			esWatchPhones(form);
			attachEngagementTracking(host, form);
			applyPreviewFormMode(form);
			form.addEventListener('submit', e => handleSubmit(host, shadow, form, e));
		});

		document.querySelectorAll('.esf-popup-trigger[data-esf-popup-id]').forEach(trigger => {
			if (trigger._osPopupHooked) return;
			trigger._osPopupHooked = true;

			const popupId = trigger.getAttribute('data-esf-popup-id');
			if (!isTemplateHostSubscribed('template.esf-popup-data[data-esf-popup-id="' + popupId + '"]')) {
				fetchGeo();
				fireEvent(trigger, 'es_page_view');
				observeTrigger(trigger);
			}

			trigger.addEventListener('click', e => {
				e.preventDefault();
				openPopup(popupId);
			});

			if (window.EmblemStudio && window.EmblemStudio.preview) openPopup(popupId);
		});

		document.querySelectorAll('.esf-popup-auto-bootstrap[data-esf-popup-id]').forEach(boot => {
			if (boot._osAutoHooked) return;
			boot._osAutoHooked = true;
			initAutoPopup(boot);
		});

		document.querySelectorAll('.esf-ribbon-bootstrap[data-esf-ribbon-id]').forEach(boot => {
			if (boot._osRibbonHooked) return;
			boot._osRibbonHooked = true;
			initRibbon(boot);
		});

		document.querySelectorAll('.esf-slide-in-bootstrap[data-esf-slide-in-id]').forEach(boot => {
			if (boot._osSlideInHooked) return;
			boot._osSlideInHooked = true;
			initSlideIn(boot);
		});
	}

	function initAutoPopup(boot) {
		const popupId = boot.getAttribute('data-esf-popup-id');
		if (!popupId) return;

		let config;
		try { config = JSON.parse(boot.getAttribute('data-esf-auto-config') || '{}'); }
		catch (e) { return; }
		if (!config) return;
		if (!config.trigger && !(window.EmblemStudio && window.EmblemStudio.preview)) return;

		if (!(window.EmblemStudio && window.EmblemStudio.preview) && isShellSuppressed(popupId, 'popup-auto')) return;

		if (!(window.EmblemStudio && window.EmblemStudio.preview) && !esSourceAllows(boot)) return;

		if (!isTemplateHostSubscribed('template.esf-popup-data[data-esf-popup-id="' + popupId + '"]')) {
			fetchGeo();
			fireEvent(boot, 'es_page_view');
		}

		const showClose = config.close_button !== false;
		const fire = (autofired) => isConnSilenced(boot) || openPopup(popupId, {
			backdropCloses: config.trigger !== 'exit' || autofired === true,
			showClose: showClose,
			onClose: function () {
				markShellDismissed(popupId, 'popup-auto', config.dismiss_behavior || 'show_again', config.dismiss_hide_hours);
			},
		});

		switch (config.trigger) {
			case 'delay': {
				setTimeout(fire, Math.max(0, +config.delay_seconds || 0) * 1000);
				break;
			}
			case 'scroll': {
				const threshold = Math.max(1, Math.min(100, +config.scroll_percent || 50)) / 100;
				const onScroll = () => {
					const max = (document.documentElement.scrollHeight || document.body.scrollHeight) - window.innerHeight;
					if (max <= 0) return;
					if ((window.scrollY || window.pageYOffset || 0) / max >= threshold) {
						window.removeEventListener('scroll', onScroll);
						fire();
					}
				};
				window.addEventListener('scroll', onScroll, { passive: true });
				break;
			}
			case 'inactivity': {
				const seconds = Math.max(5, +config.inactivity_seconds || 30);
				let timer = setTimeout(fire, seconds * 1000);
				const reset = () => { clearTimeout(timer); timer = setTimeout(fire, seconds * 1000); };
				['mousemove', 'keydown', 'touchstart', 'scroll', 'click'].forEach(evt => {
					window.addEventListener(evt, reset, { passive: true });
				});
				break;
			}
			case 'exit': {
				let fired = false;
				let expired = false;
				const onMouseLeave = e => { if (e.clientY <= 0) fireOnce(); };
				const onBlur = () => { if (document.visibilityState === 'visible') fireOnce(); };
				const onVisibility = () => { if (document.hidden) fireOnce(); };
				const disarm = () => {
					document.removeEventListener('mouseleave', onMouseLeave);
					window.removeEventListener('blur', onBlur);
					document.removeEventListener('visibilitychange', onVisibility);
				};
				function fireOnce(viaWindow) {
					if (fired || expired) return;
					fired = true;
					disarm();
					fire(viaWindow === true);
				}
				const arm = () => {
					if (fired || expired) return;
					document.addEventListener('mouseleave', onMouseLeave);
					window.addEventListener('blur', onBlur);
					if (config.exit_include_hidden) {
						document.addEventListener('visibilitychange', onVisibility);
					}
				};
				const exitWindowMs = Math.max(0, +config.exit_window_seconds || 0) * 1000;
				if (exitWindowMs > 0) {
					setTimeout(() => {
						if (fired) return;
						if (config.exit_window_autofire) { fireOnce(true); return; }
						expired = true;
						disarm();
					}, exitWindowMs);
				}
				const exitBufferMs = Math.max(0, +config.exit_buffer_seconds || 0) * 1000;
				if (exitBufferMs > 0) setTimeout(arm, exitBufferMs); else arm();
				break;
			}
		}
	}

	function observeTrigger(trigger) {
		if (!('IntersectionObserver' in window)) {
			fireEvent(trigger, 'es_trigger_view');
			return;
		}
		let fired = false;
		const obs = new IntersectionObserver((entries) => {
			entries.forEach(entry => {
				if (!fired && entry.isIntersecting && entry.intersectionRatio >= 0.1) {
					fired = true;
					fireEvent(trigger, 'es_trigger_view');
					obs.disconnect();
				}
			});
		}, { threshold: [0.1] });
		obs.observe(trigger);
	}

	function esAutoCloseCss(scope, btn) {
		var sel = scope + '[data-esf-close-theme="auto"] ' + btn;
		var cross = "url(\"data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 26 26'><path d='M9.5 9.5l7 7M16.5 9.5l-7 7' stroke='rgba(0,0,0,0.7)' stroke-width='1.6' stroke-linecap='round' fill='none'/></svg>\")";
		var ring = 'radial-gradient(circle at 50% 50%,transparent 0 11.6px,rgba(0,0,0,.15) 11.9px 12.5px,transparent 12.8px)';
		var fill = 'radial-gradient(circle at 50% 50%,rgba(0,0,0,.10) 0 11.8px,transparent 12.1px)';
		var mask = cross + ',' + ring + ',' + fill;
		var sizes = '26px 26px,26px 26px,26px 26px';
		var filter = function (c) { return 'blur(3px) grayscale(1) invert(1) contrast(' + c + ')'; };
		return '@supports (((-webkit-mask-image:none) or (mask-image:none)) and ((-webkit-backdrop-filter:invert(1)) or (backdrop-filter:invert(1)))){' +
			sel + '{background:transparent!important;border:0!important;box-shadow:none!important;' +
			'-webkit-backdrop-filter:' + filter(3) + '!important;backdrop-filter:' + filter(3) + '!important;' +
			'-webkit-mask-image:' + mask + '!important;mask-image:' + mask + '!important;' +
			'-webkit-mask-size:' + sizes + '!important;mask-size:' + sizes + '!important;' +
			'-webkit-mask-repeat:no-repeat!important;mask-repeat:no-repeat!important;' +
			'-webkit-mask-position:center,center,center!important;mask-position:center,center,center!important;}' +
			sel + ' svg{display:none!important;}' +
			sel + ':hover{background:transparent!important;' +
			'-webkit-backdrop-filter:' + filter(5) + '!important;backdrop-filter:' + filter(5) + '!important;}}';
	}

	function esCloseTheme(v) {
		return (v === 'dark' || v === 'auto') ? v : 'light';
	}

	function ensurePopupStyles() {
		if (document.getElementById('esf-popup-styles')) return;
		const style = document.createElement('style');
		style.id = 'esf-popup-styles';
		style.textContent =
			'.esf-popup-overlay{position:fixed;inset:0;z-index:99999;' +
			'background:rgba(15,17,21,.55);' +
			'-webkit-backdrop-filter:blur(8px) saturate(120%);backdrop-filter:blur(8px) saturate(120%);' +
			'display:flex;justify-content:safe center;align-items:safe center;padding:24px;overflow:auto;' +
			'animation:esf-popup-fade .18s ease-out both;}' +
			'.esf-popup-overlay[data-fullscreen="1"]{padding:0;}' +
			'.esf-popup-modal{position:relative;max-width:min(92vw,var(--esf-max-width,720px));margin:0;overflow:visible;' +
			'background:transparent;animation:esf-popup-rise .22s ease-out both;}' +
			'.esf-popup-modal[data-fullscreen="1"]{max-width:100vw;width:100vw;height:100vh;border-radius:0;margin:0;}' +
			'.esf-popup-content{position:relative;min-width:min(320px,var(--esf-max-width,720px),92vw);overflow:visible;}' +
			'.esf-popup-overlay{scrollbar-width:thin;scrollbar-color:rgba(190,190,190,0.5) transparent;}' +
			'.esf-popup-overlay::-webkit-scrollbar{width:8px;height:8px;}' +
			'.esf-popup-overlay::-webkit-scrollbar-track{background:transparent;}' +
			'.esf-popup-overlay::-webkit-scrollbar-thumb{background:rgba(190,190,190,0.5);border-radius:4px;}' +
			'.esf-popup-overlay::-webkit-scrollbar-thumb:hover{background:rgba(150,150,150,0.5);}' +
			'.esf-popup-overlay::-webkit-scrollbar-button{display:none;width:0;height:0;}' +
			'.esf-popup-overlay::-webkit-scrollbar-corner{background:transparent;}' +
			'.esf-popup-content[data-fullscreen="1"]{height:100vh;overflow:auto;-webkit-overflow-scrolling:touch;display:flex;flex-direction:column;justify-content:safe center;}' +
			'.esf-popup-close{all:revert!important;' +
			'position:absolute!important;top:12px!important;right:12px!important;z-index:10!important;' +
			'width:26px!important;height:26px!important;min-width:0!important;min-height:0!important;' +
			'padding:0!important;margin:0!important;' +
			'display:inline-flex!important;align-items:center!important;justify-content:center!important;' +
			'border:1px solid var(--esf-close-border,rgba(255,255,255,0.15))!important;border-radius:50%!important;' +
			'background:var(--esf-close-bg,rgba(255,255,255,0.10))!important;color:var(--esf-close-fg,rgba(255,255,255,0.7))!important;cursor:pointer!important;' +
			'-webkit-backdrop-filter:blur(6px)!important;backdrop-filter:blur(6px)!important;' +
			'text-shadow:none!important;text-decoration:none!important;letter-spacing:0!important;opacity:1!important;' +
			'transition:background .15s, color .15s, transform .25s!important;}' +
			'.esf-popup-close:hover{background:var(--esf-close-hover-bg,rgba(255,255,255,0.18))!important;color:var(--esf-close-hover-fg,#fff)!important;transform:rotate(90deg)!important;}' +
			'.esf-popup-close:focus-visible{outline:2px solid #2271b1!important;outline-offset:2px!important;}' +
			'.esf-popup-overlay[data-esf-close-theme="dark"]{--esf-close-fg:rgba(0,0,0,0.55);--esf-close-bg:rgba(0,0,0,0.06);--esf-close-border:rgba(0,0,0,0.12);--esf-close-hover-fg:#1d2327;--esf-close-hover-bg:rgba(0,0,0,0.10);}' +
			esAutoCloseCss('.esf-popup-overlay', '.esf-popup-close') +
			'.esf-popup-content .esf-host{display:block;isolation:isolate;}' +
			'html.esf-popup-open,body.esf-popup-open{overflow:hidden;}' +
			'@keyframes esf-popup-fade{from{opacity:0}to{opacity:1}}' +
			'@keyframes esf-popup-rise{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}';
		document.head.appendChild(style);
	}

	function esCardRect(root) {
		let box = null;
		for (const el of root.children) {
			if (el.tagName === 'STYLE' || el.tagName === 'SCRIPT' || el.tagName === 'TEMPLATE') continue;
			const r = el.getBoundingClientRect();
			if (r.width === 0 && r.height === 0) continue;
			box = box
				? { left: Math.min(box.left, r.left), top: Math.min(box.top, r.top), right: Math.max(box.right, r.right) }
				: { left: r.left, top: r.top, right: r.right };
		}
		return box;
	}

	function openPopup(popupId, opts) {
		if (!popupId) return;
		opts = opts || {};
		const showClose = opts.showClose !== false;
		const onCloseCb = opts.onClose;

		const existing = document.querySelector('.esf-popup-overlay[data-esf-popup-id="' + popupId + '"]');
		if (existing) return;

		const tpl = document.querySelector('template.esf-popup-data[data-esf-popup-id="' + popupId + '"]');
		if (!tpl) return;

		ensurePopupStyles();

		const overlay = document.createElement('div');
		overlay.className = 'esf-popup-overlay';
		overlay.dataset.esfPopupId = popupId;

		const modal = document.createElement('div');
		modal.className = 'esf-popup-modal';

		const content = document.createElement('div');
		content.className = 'esf-popup-content';

		const cloned = tpl.content.querySelector('.esf-host');
		if (!cloned) return;
		const host = cloned.cloneNode(true);
		content.appendChild(host);

		const maxWidth = parseInt(host.getAttribute('data-esf-max-width'), 10);
		if (maxWidth > 0) {
			modal.style.setProperty('--esf-max-width', maxWidth + 'px');
		}

		if (host.getAttribute('data-esf-fullscreen') === '1') {
			overlay.dataset.fullscreen = '1';
			modal.dataset.fullscreen = '1';
			content.dataset.fullscreen = '1';
		}

		const overlayCloseTheme = esCloseTheme(host.getAttribute('data-esf-close-theme'));
		if (overlayCloseTheme !== 'light') {
			overlay.dataset.esfCloseTheme = overlayCloseTheme;
		}

		let closeBtn = null;
		if (showClose) {
			closeBtn = document.createElement('button');
			closeBtn.type = 'button';
			closeBtn.className = 'esf-popup-close';
			closeBtn.setAttribute('aria-label', 'Close');
			closeBtn.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6l-12 12"/></svg>';
		}

		modal.appendChild(content);
		if (closeBtn) (content.dataset.fullscreen === '1' ? content : modal).appendChild(closeBtn);
		overlay.appendChild(modal);
		document.body.appendChild(overlay);
		document.documentElement.classList.add('esf-popup-open');
		document.body.classList.add('esf-popup-open');

		const isFull = content.dataset.fullscreen === '1';
		let cardRoot = null;
		let closeObserver = null;
		const syncCloseOffset = () => {
			if (!closeBtn) return;
			if (isFull && cardRoot) {
				const card = esCardRect(cardRoot);
				if (card) {
					const box = content.getBoundingClientRect();
					const top = card.top - box.top + content.scrollTop + 12;
					const left = card.right - box.left + content.scrollLeft - 12 - closeBtn.offsetWidth;
					closeBtn.style.setProperty('top', top + 'px', 'important');
					closeBtn.style.setProperty('left', left + 'px', 'important');
					closeBtn.style.setProperty('right', 'auto', 'important');
					return;
				}
			}
			const sbw = Math.max(0, content.offsetWidth - content.clientWidth);
			closeBtn.style.setProperty('right', ( 12 + sbw ) + 'px', 'important');
		};
		if (closeBtn && window.ResizeObserver) {
			closeObserver = new ResizeObserver(syncCloseOffset);
			closeObserver.observe(content);
			if (isFull) closeObserver.observe(host);
		}

		function close() {
			if (closeObserver) closeObserver.disconnect();
			overlay.remove();
			document.documentElement.classList.remove('esf-popup-open');
			document.body.classList.remove('esf-popup-open');
			document.removeEventListener('keydown', onKey);
			if (typeof onCloseCb === 'function') onCloseCb();
		}
		function onKey(e) { if (e.key === 'Escape') close(); }
		if (closeBtn) closeBtn.addEventListener('click', function () { fireClickEvent(host, '__close__'); close(); });
		if (showClose && opts.backdropCloses !== false) {
			overlay.addEventListener('click', e => { if (e.target === overlay) { fireClickEvent(host, '__backdrop__'); close(); } });
		}
		document.addEventListener('keydown', onKey);

		const shadow = mount(host);
		if (!shadow) return;
		cardRoot = shadow;
		syncCloseOffset();
		shadow.querySelectorAll('img').forEach(img => {
			if (!img.complete) img.addEventListener('load', syncCloseOffset);
		});
		if (host.getAttribute('data-esf-subscribed') !== '1') fireEvent(host, 'es_view');
		attachClickTracking(host, shadow);

		const form = shadow.querySelector('form');
		if (!form) return;
		injectHoneypot(form);
		esWatchPhones(form);
		attachEngagementTracking(host, form);
		applyPreviewFormMode(form);
		form.addEventListener('submit', e => handleSubmit(host, shadow, form, e));
	}

	function initRibbon(boot) {
		const ribbonId = boot.getAttribute('data-esf-ribbon-id');
		if (!ribbonId) return;

		let config;
		try { config = JSON.parse(boot.getAttribute('data-esf-auto-config') || '{}'); }
		catch (e) { return; }
		if (!config) return;
		if (!config.trigger && !(window.EmblemStudio && window.EmblemStudio.preview)) return;

		if (!(window.EmblemStudio && window.EmblemStudio.preview) && isShellSuppressed(ribbonId, 'ribbon')) return;

		if (!(window.EmblemStudio && window.EmblemStudio.preview) && !esSourceAllows(boot)) return;

		if (!isTemplateHostSubscribed('template.esf-ribbon-data[data-esf-ribbon-id="' + ribbonId + '"]')) {
			fetchGeo();
			fireEvent(boot, 'es_page_view');
		}

		const position  = boot.getAttribute('data-esf-position') === 'bottom' ? 'bottom' : 'top';
		const showClose = config.close_button !== false;
		const sticky    = config.sticky !== false;
		const fire = () => isConnSilenced(boot) || openRibbon(ribbonId, position, {
			showClose: showClose,
			sticky: sticky,
			onClose: function () {
				markShellDismissed(ribbonId, 'ribbon', config.dismiss_behavior || 'show_again', config.dismiss_hide_hours);
			},
		});

		switch (config.trigger) {
			case 'delay': {
				setTimeout(fire, Math.max(0, +config.delay_seconds || 0) * 1000);
				break;
			}
			case 'scroll': {
				const threshold = Math.max(1, Math.min(100, +config.scroll_percent || 50)) / 100;
				const onScroll = () => {
					const max = (document.documentElement.scrollHeight || document.body.scrollHeight) - window.innerHeight;
					if (max <= 0) return;
					if ((window.scrollY || window.pageYOffset || 0) / max >= threshold) {
						window.removeEventListener('scroll', onScroll);
						fire();
					}
				};
				window.addEventListener('scroll', onScroll, { passive: true });
				break;
			}
			case 'inactivity': {
				const seconds = Math.max(5, +config.inactivity_seconds || 30);
				let timer = setTimeout(fire, seconds * 1000);
				const reset = () => { clearTimeout(timer); timer = setTimeout(fire, seconds * 1000); };
				['mousemove', 'keydown', 'touchstart', 'scroll', 'click'].forEach(evt => {
					window.addEventListener(evt, reset, { passive: true });
				});
				break;
			}
			case 'exit': {
				let fired = false;
				let expired = false;
				const onMouseLeave = e => { if (e.clientY <= 0) fireOnce(); };
				const onBlur = () => { if (document.visibilityState === 'visible') fireOnce(); };
				const onVisibility = () => { if (document.hidden) fireOnce(); };
				const disarm = () => {
					document.removeEventListener('mouseleave', onMouseLeave);
					window.removeEventListener('blur', onBlur);
					document.removeEventListener('visibilitychange', onVisibility);
				};
				function fireOnce(viaWindow) {
					if (fired || expired) return;
					fired = true;
					disarm();
					fire(viaWindow === true);
				}
				const arm = () => {
					if (fired || expired) return;
					document.addEventListener('mouseleave', onMouseLeave);
					window.addEventListener('blur', onBlur);
					if (config.exit_include_hidden) {
						document.addEventListener('visibilitychange', onVisibility);
					}
				};
				const exitWindowMs = Math.max(0, +config.exit_window_seconds || 0) * 1000;
				if (exitWindowMs > 0) {
					setTimeout(() => {
						if (fired) return;
						if (config.exit_window_autofire) { fireOnce(true); return; }
						expired = true;
						disarm();
					}, exitWindowMs);
				}
				const exitBufferMs = Math.max(0, +config.exit_buffer_seconds || 0) * 1000;
				if (exitBufferMs > 0) setTimeout(arm, exitBufferMs); else arm();
				break;
			}
		}
	}

	function ensureRibbonStyles() {
		if (document.getElementById('esf-ribbon-styles')) return;
		const style = document.createElement('style');
		style.id = 'esf-ribbon-styles';
		style.textContent =
			'.esf-ribbon{position:fixed;left:0;right:0;z-index:99998;' +
			'box-sizing:border-box;animation:esf-ribbon-in .5s ease-out both;}' +
			'.esf-ribbon[data-position="top"]{top:0;}' +
			'.esf-ribbon[data-position="bottom"]{bottom:0;animation-name:esf-ribbon-in-bottom;}' +
			'body.admin-bar .esf-ribbon[data-sticky="1"][data-position="top"]{top:32px;}' +
			'@media screen and (max-width:782px){' +
			'body.admin-bar .esf-ribbon[data-sticky="1"][data-position="top"]{top:46px;}' +
			'}' +
			'.esf-ribbon[data-sticky="0"]{position:relative;top:auto;bottom:auto;' +
			'animation-name:esf-ribbon-fade;}' +
			'.esf-ribbon .esf-host{display:block;isolation:isolate;}' +
			'.esf-ribbon-close{all:revert!important;' +
			'position:absolute!important;top:12px!important;right:12px!important;z-index:2!important;' +
			'width:26px!important;height:26px!important;min-width:0!important;min-height:0!important;' +
			'padding:0!important;margin:0!important;' +
			'display:inline-flex!important;align-items:center!important;justify-content:center!important;' +
			'border:1px solid var(--esf-close-border,rgba(255,255,255,0.15))!important;border-radius:50%!important;' +
			'background:var(--esf-close-bg,rgba(255,255,255,0.10))!important;color:var(--esf-close-fg,rgba(255,255,255,0.7))!important;cursor:pointer!important;' +
			'-webkit-backdrop-filter:blur(6px)!important;backdrop-filter:blur(6px)!important;' +
			'text-shadow:none!important;text-decoration:none!important;letter-spacing:0!important;opacity:1!important;' +
			'transition:background .15s, color .15s, transform .25s!important;}' +
			'.esf-ribbon-close:hover{background:var(--esf-close-hover-bg,rgba(255,255,255,0.18))!important;color:var(--esf-close-hover-fg,#fff)!important;transform:rotate(90deg)!important;}' +
			'.esf-ribbon-close:focus-visible{outline:2px solid #2271b1!important;outline-offset:2px!important;}' +
			'.esf-ribbon[data-esf-close-theme="dark"]{--esf-close-fg:rgba(0,0,0,0.55);--esf-close-bg:rgba(0,0,0,0.06);--esf-close-border:rgba(0,0,0,0.12);--esf-close-hover-fg:#1d2327;--esf-close-hover-bg:rgba(0,0,0,0.10);}' +
			esAutoCloseCss('.esf-ribbon', '.esf-ribbon-close') +
			'@keyframes esf-ribbon-in{from{transform:translateY(-100%)}to{transform:translateY(0)}}' +
			'@keyframes esf-ribbon-in-bottom{from{transform:translateY(100%)}to{transform:translateY(0)}}' +
			'@keyframes esf-ribbon-fade{from{opacity:0}to{opacity:1}}';
		document.head.appendChild(style);
	}

	function openRibbon(ribbonId, position, opts) {
		if (!ribbonId) return;
		opts = opts || {};
		var showClose = opts.showClose !== false;
		var sticky    = opts.sticky !== false;
		var onClose   = opts.onClose;

		if (document.querySelector('.esf-ribbon[data-esf-ribbon-id="' + ribbonId + '"]')) return;

		const tpl = document.querySelector('template.esf-ribbon-data[data-esf-ribbon-id="' + ribbonId + '"]');
		if (!tpl) return;

		ensureRibbonStyles();

		const ribbon = document.createElement('div');
		ribbon.className = 'esf-ribbon';
		ribbon.dataset.esfRibbonId = ribbonId;
		ribbon.dataset.position = position;
		ribbon.dataset.sticky = sticky ? '1' : '0';

		const cloned = tpl.content.querySelector('.esf-host');
		if (!cloned) return;
		const host = cloned.cloneNode(true);
		ribbon.appendChild(host);

		const ribbonCloseTheme = esCloseTheme(host.getAttribute('data-esf-close-theme'));
		if (ribbonCloseTheme !== 'light') {
			ribbon.dataset.esfCloseTheme = ribbonCloseTheme;
		}

		let closeBtn = null;
		if (showClose) {
			closeBtn = document.createElement('button');
			closeBtn.type = 'button';
			closeBtn.className = 'esf-ribbon-close';
			closeBtn.setAttribute('aria-label', 'Close');
			closeBtn.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6l-12 12"/></svg>';
			ribbon.appendChild(closeBtn);
		}

		if (!sticky && position !== 'bottom') {
			document.body.insertBefore(ribbon, document.body.firstChild);
		} else {
			document.body.appendChild(ribbon);
		}

		const padProp = position === 'bottom' ? 'paddingBottom' : 'paddingTop';
		const originalPad = document.body.style[padProp];
		const originalTransition = document.body.style.transition;
		let ro = null;
		if (sticky) {
			document.body.style.transition = (padProp === 'paddingTop' ? 'padding-top' : 'padding-bottom') + ' 0.5s ease-out';
			let ribbonHeightApplied = 0;
			function applyPad() {
				const h = ribbon.getBoundingClientRect().height;
				if (h === ribbonHeightApplied) return;
				ribbonHeightApplied = h;
				document.body.style[padProp] = h + 'px';
				if (position === 'bottom') document.documentElement.style.setProperty('--esf-ribbon-bottom-h', h + 'px');
			}
			applyPad();
			if (typeof ResizeObserver === 'function') {
				ro = new ResizeObserver(applyPad);
				ro.observe(ribbon);
			} else {
				setTimeout(applyPad, 250);
			}
		}

		function close() {
			ribbon.style.transition = 'transform 0.5s ease-out';
			ribbon.style.transform = position === 'bottom' ? 'translateY(100%)' : 'translateY(-100%)';
			if (sticky) document.body.style[padProp] = originalPad || '';
			if (sticky && position === 'bottom') document.documentElement.style.setProperty('--esf-ribbon-bottom-h', '0px');
			setTimeout(function () {
				ribbon.remove();
				if (sticky) document.body.style.transition = originalTransition || '';
				if (ro) ro.disconnect();
				if (typeof onClose === 'function') onClose();
			}, 500);
		}
		if (closeBtn) closeBtn.addEventListener('click', function () { fireClickEvent(host, '__close__'); close(); });

		const shadow = mount(host);
		if (!shadow) return;
		if (host.getAttribute('data-esf-subscribed') !== '1') fireEvent(host, 'es_view');
		attachClickTracking(host, shadow);

		const form = shadow.querySelector('form');
		if (!form) return;
		injectHoneypot(form);
		esWatchPhones(form);
		attachEngagementTracking(host, form);
		applyPreviewFormMode(form);
		form.addEventListener('submit', e => handleSubmit(host, shadow, form, e));
	}

	function initSlideIn(boot) {
		const slideInId = boot.getAttribute('data-esf-slide-in-id');
		if (!slideInId) return;

		let config;
		try { config = JSON.parse(boot.getAttribute('data-esf-auto-config') || '{}'); }
		catch (e) { return; }
		if (!config) return;
		if (!config.trigger && !(window.EmblemStudio && window.EmblemStudio.preview)) return;

		if (!(window.EmblemStudio && window.EmblemStudio.preview) && isShellSuppressed(slideInId, 'slide-in')) return;

		if (!(window.EmblemStudio && window.EmblemStudio.preview) && !esSourceAllows(boot)) return;

		if (!isTemplateHostSubscribed('template.esf-slide-in-data[data-esf-slide-in-id="' + slideInId + '"]')) {
			fetchGeo();
			fireEvent(boot, 'es_page_view');
		}

		const corner    = boot.getAttribute('data-esf-corner') === 'bottom-left' ? 'bottom-left' : 'bottom-right';
		const showClose = config.close_button !== false;
		const fire = () => isConnSilenced(boot) || openSlideIn(slideInId, corner, {
			showClose: showClose,
			onClose: function () {
				markShellDismissed(slideInId, 'slide-in', config.dismiss_behavior || 'show_again', config.dismiss_hide_hours);
			},
		});

		switch (config.trigger) {
			case 'delay': {
				setTimeout(fire, Math.max(0, +config.delay_seconds || 0) * 1000);
				break;
			}
			case 'scroll': {
				const threshold = Math.max(1, Math.min(100, +config.scroll_percent || 50)) / 100;
				const onScroll = () => {
					const max = (document.documentElement.scrollHeight || document.body.scrollHeight) - window.innerHeight;
					if (max <= 0) return;
					if ((window.scrollY || window.pageYOffset || 0) / max >= threshold) {
						window.removeEventListener('scroll', onScroll);
						fire();
					}
				};
				window.addEventListener('scroll', onScroll, { passive: true });
				break;
			}
			case 'inactivity': {
				const seconds = Math.max(5, +config.inactivity_seconds || 30);
				let timer = setTimeout(fire, seconds * 1000);
				const reset = () => { clearTimeout(timer); timer = setTimeout(fire, seconds * 1000); };
				['mousemove', 'keydown', 'touchstart', 'scroll', 'click'].forEach(evt => {
					window.addEventListener(evt, reset, { passive: true });
				});
				break;
			}
			case 'exit': {
				let fired = false;
				let expired = false;
				const onMouseLeave = e => { if (e.clientY <= 0) fireOnce(); };
				const onBlur = () => { if (document.visibilityState === 'visible') fireOnce(); };
				const onVisibility = () => { if (document.hidden) fireOnce(); };
				const disarm = () => {
					document.removeEventListener('mouseleave', onMouseLeave);
					window.removeEventListener('blur', onBlur);
					document.removeEventListener('visibilitychange', onVisibility);
				};
				function fireOnce(viaWindow) {
					if (fired || expired) return;
					fired = true;
					disarm();
					fire(viaWindow === true);
				}
				const arm = () => {
					if (fired || expired) return;
					document.addEventListener('mouseleave', onMouseLeave);
					window.addEventListener('blur', onBlur);
					if (config.exit_include_hidden) {
						document.addEventListener('visibilitychange', onVisibility);
					}
				};
				const exitWindowMs = Math.max(0, +config.exit_window_seconds || 0) * 1000;
				if (exitWindowMs > 0) {
					setTimeout(() => {
						if (fired) return;
						if (config.exit_window_autofire) { fireOnce(true); return; }
						expired = true;
						disarm();
					}, exitWindowMs);
				}
				const exitBufferMs = Math.max(0, +config.exit_buffer_seconds || 0) * 1000;
				if (exitBufferMs > 0) setTimeout(arm, exitBufferMs); else arm();
				break;
			}
		}
	}

	function ensureSlideInStyles() {
		if (document.getElementById('esf-slide-in-styles')) return;
		const style = document.createElement('style');
		style.id = 'esf-slide-in-styles';
		style.textContent =
			'.esf-slide-in{position:fixed;bottom:calc(20px + var(--esf-ribbon-bottom-h, 0px));transition:bottom .5s ease-out;z-index:99998;' +
			'max-width:min(92vw,var(--esf-max-width,380px));' +
			'min-width:min(320px,var(--esf-max-width,380px),92vw);' +
			'box-sizing:border-box;animation:0.5s ease-out both;}' +
			'.esf-slide-in[data-corner="bottom-right"]{right:20px;animation-name:esf-slide-in-from-right;}' +
			'.esf-slide-in[data-corner="bottom-left"]{left:20px;animation-name:esf-slide-in-from-left;}' +
			'.esf-slide-in .esf-host{display:block;isolation:isolate;}' +
			'.esf-slide-in-close{all:revert!important;' +
			'position:absolute!important;top:12px!important;z-index:2!important;' +
			'width:26px!important;height:26px!important;min-width:0!important;min-height:0!important;' +
			'padding:0!important;margin:0!important;' +
			'display:inline-flex!important;align-items:center!important;justify-content:center!important;' +
			'border:1px solid var(--esf-close-border,rgba(255,255,255,0.15))!important;border-radius:50%!important;' +
			'background:var(--esf-close-bg,rgba(255,255,255,0.10))!important;color:var(--esf-close-fg,rgba(255,255,255,0.7))!important;cursor:pointer!important;' +
			'-webkit-backdrop-filter:blur(6px)!important;backdrop-filter:blur(6px)!important;' +
			'text-shadow:none!important;text-decoration:none!important;letter-spacing:0!important;opacity:1!important;' +
			'transition:background .15s, color .15s, transform .25s!important;}' +
			'.esf-slide-in[data-corner="bottom-right"] .esf-slide-in-close{left:12px!important;right:auto!important;}' +
			'.esf-slide-in[data-corner="bottom-left"]  .esf-slide-in-close{right:12px!important;left:auto!important;}' +
			'.esf-slide-in-close:hover{background:var(--esf-close-hover-bg,rgba(255,255,255,0.18))!important;color:var(--esf-close-hover-fg,#fff)!important;transform:rotate(90deg)!important;}' +
			'.esf-slide-in-close:focus-visible{outline:2px solid #2271b1!important;outline-offset:2px!important;}' +
			'.esf-slide-in[data-esf-close-theme="dark"]{--esf-close-fg:rgba(0,0,0,0.55);--esf-close-bg:rgba(0,0,0,0.06);--esf-close-border:rgba(0,0,0,0.12);--esf-close-hover-fg:#1d2327;--esf-close-hover-bg:rgba(0,0,0,0.10);}' +
			esAutoCloseCss('.esf-slide-in', '.esf-slide-in-close') +
			'@keyframes esf-slide-in-from-right{from{transform:translateX(calc(100% + 30px))}to{transform:translateX(0)}}' +
			'@keyframes esf-slide-in-from-left{from{transform:translateX(calc(-100% - 30px))}to{transform:translateX(0)}}';
		document.head.appendChild(style);
	}

	function openSlideIn(slideInId, corner, opts) {
		if (!slideInId) return;
		opts = opts || {};
		var showClose = opts.showClose !== false;
		var onClose   = opts.onClose;

		if (document.querySelector('.esf-slide-in[data-esf-slide-in-id="' + slideInId + '"]')) return;

		const tpl = document.querySelector('template.esf-slide-in-data[data-esf-slide-in-id="' + slideInId + '"]');
		if (!tpl) return;

		ensureSlideInStyles();

		const card = document.createElement('div');
		card.className = 'esf-slide-in';
		card.dataset.esfSlideInId = slideInId;
		card.dataset.corner = corner;

		const cloned = tpl.content.querySelector('.esf-host');
		if (!cloned) return;
		const cardCloseTheme = esCloseTheme(cloned.getAttribute('data-esf-close-theme'));
		if (cardCloseTheme !== 'light') {
			card.dataset.esfCloseTheme = cardCloseTheme;
		}
		const host = cloned.cloneNode(true);
		card.appendChild(host);

		const maxWidth = parseInt(host.getAttribute('data-esf-max-width'), 10);
		if (maxWidth > 0) {
			card.style.setProperty('--esf-max-width', maxWidth + 'px');
		}

		let closeBtn = null;
		if (showClose) {
			closeBtn = document.createElement('button');
			closeBtn.type = 'button';
			closeBtn.className = 'esf-slide-in-close';
			closeBtn.setAttribute('aria-label', 'Close');
			closeBtn.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6l-12 12"/></svg>';
			card.appendChild(closeBtn);
		}

		document.body.appendChild(card);

		function close() {
			card.style.transition = 'transform 0.5s ease-out';
			card.style.transform = corner === 'bottom-left'
				? 'translateX(calc(-100% - 30px))'
				: 'translateX(calc(100% + 30px))';
			setTimeout(function () {
				card.remove();
				if (typeof onClose === 'function') onClose();
			}, 500);
		}
		if (closeBtn) closeBtn.addEventListener('click', function () { fireClickEvent(host, '__close__'); close(); });

		const shadow = mount(host);
		if (!shadow) return;
		if (host.getAttribute('data-esf-subscribed') !== '1') fireEvent(host, 'es_view');
		attachClickTracking(host, shadow);

		const form = shadow.querySelector('form');
		if (!form) return;
		injectHoneypot(form);
		esWatchPhones(form);
		attachEngagementTracking(host, form);
		applyPreviewFormMode(form);
		form.addEventListener('submit', e => handleSubmit(host, shadow, form, e));
	}

	function esPreviewLinkHint(anchorEl, text) {
		try {
			var id = 'esf-preview-link-hint', el = document.getElementById(id);
			if (!el) {
				el = document.createElement('div');
				el.id = id;
				el.style.cssText = 'position:fixed;z-index:2147483647;background:rgba(15,23,42,.92);color:#fff;'
					+ 'font:600 12px/1.4 Montserrat,system-ui,sans-serif;padding:6px 10px;border-radius:8px;'
					+ 'box-shadow:0 6px 20px rgba(0,0,0,.25);pointer-events:none;opacity:0;transition:opacity .12s;'
					+ 'max-width:min(360px,90vw);white-space:normal;overflow-wrap:anywhere;';
				(document.body || document.documentElement).appendChild(el);
			}
			el.textContent = text;
			var r = anchorEl && anchorEl.getBoundingClientRect ? anchorEl.getBoundingClientRect() : null;
			if (r && r.width) {
				el.style.top = Math.min(r.bottom + 8, window.innerHeight - 40) + 'px';
				el.style.left = Math.max(8, Math.min(r.left, window.innerWidth - 200)) + 'px';
				el.style.right = 'auto'; el.style.bottom = 'auto'; el.style.transform = 'none';
			} else {
				el.style.top = 'auto'; el.style.bottom = '18px'; el.style.left = '50%'; el.style.right = 'auto'; el.style.transform = 'translateX(-50%)';
			}
			clearTimeout(el._t);
			el.style.opacity = '1';
			el._t = setTimeout(function () { el.style.opacity = '0'; }, 2200);
		} catch (e) { }
	}

	function installPreviewLinkGuard() {
		document.addEventListener('click', function (e) {
			if (!(window.EmblemStudio && window.EmblemStudio.preview)) return;
			var path = (typeof e.composedPath === 'function') ? e.composedPath() : [e.target];
			var a = null;
			for (var i = 0; i < path.length; i++) {
				var n = path[i];
				if (!n || n.nodeType !== 1) continue;
				if (n.classList && (n.classList.contains('esf-inspect-close') || n.classList.contains('esf-ribbon-close') || n.classList.contains('esf-popup-close'))) return;
				if (n.tagName === 'A' && n.hasAttribute && n.hasAttribute('href')) { a = n; break; }
			}
			if (!a) return;
			e.preventDefault();
			e.stopPropagation();
			var raw = (a.getAttribute('href') || '').trim();
			var navigable = raw && raw.charAt(0) !== '#' && raw.slice(0, 11).toLowerCase() !== 'javascript:';
			var dest = navigable ? (a.href || raw) : raw;
			esPreviewLinkHint(a, dest ? ('This opens ' + dest) : 'This link has no destination');
		}, true);
	}

	installPreviewLinkGuard();

	esDataApi(esHost);
	function esOpenQueue() {
		const run = function (fn) {
			if (typeof fn !== 'function') return;
			try { fn(esHost); } catch (e) { console.warn('[Emblem Studio] a queued callback threw', e); }
		};
		const waiting = Array.isArray(esHost.q) ? esHost.q.slice() : [];
		esHost.loaded = true;
		esHost.q = { push: function (fn) { run(fn); return 1; } };
		waiting.forEach(run);
	}
	ready(function () { esOpenQueue(); init(); });
})();
