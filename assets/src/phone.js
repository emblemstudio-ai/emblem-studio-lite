import { parsePhoneNumberFromString, getCountryCallingCode, isSupportedCountry } from 'libphonenumber-js/max';

function supported(c) {
	c = String(c || '').toUpperCase();
	return /^[A-Z]{2}$/.test(c) && isSupportedCountry(c) ? c : null;
}

function check(raw, countries) {
	let s = String(raw || '').trim();
	if (s.slice(0, 2) === '00') s = '+' + s.slice(2);
	const guesses = (countries || []).map(supported).filter(Boolean);
	const code = guesses.length ? '+' + getCountryCallingCode(guesses[0]) : '';

	if (s.charAt(0) === '+') {
		const n = parsePhoneNumberFromString(s);
		return n && n.isValid()
			? { e164: n.number, problem: null, code: code }
			: { e164: null, problem: 'invalid', code: code };
	}
	for (let i = 0; i < guesses.length; i++) {
		const n = parsePhoneNumberFromString(s, guesses[i]);
		if (n && n.isValid()) return { e164: n.number, problem: null, code: code };
	}
	return { e164: null, problem: guesses.length ? 'invalid' : 'no_code', code: code };
}

window.EmblemStudioPhone = { check: check };
document.dispatchEvent(new CustomEvent('emblemstudio:phone-ready'));
