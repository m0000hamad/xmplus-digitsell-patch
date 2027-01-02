{literal}
	/*
	 * Minimal QR encoder (byte mode, versions 1-40), after Project Nayuki's
	 * qrcodegen (MIT). Returns { size, dark(x, y) }.
	 */
	function dsQrEncode(text) {
		var ECC = [
			[-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
			[-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
			[-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
			[-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30]
		];
		var BLOCKS = [
			[-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
			[-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
			[-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
			[-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81]
		];
		var FORMAT = [1, 0, 3, 2]; // L M Q H

		function rawModules(ver) {
			var n = (16 * ver + 128) * ver + 64;
			if (ver >= 2) {
				var a = Math.floor(ver / 7) + 2;
				n -= (25 * a - 10) * a - 55;
				if (ver >= 7) { n -= 36; }
			}
			return n;
		}
		function dataCodewords(ver, ecl) {
			return Math.floor(rawModules(ver) / 8) - ECC[ecl][ver] * BLOCKS[ecl][ver];
		}
		function bit(x, i) { return ((x >>> i) & 1) !== 0; }
		function gfMul(x, y) {
			var z = 0;
			for (var i = 7; i >= 0; i--) {
				z = (z << 1) ^ ((z >>> 7) * 0x11D);
				z ^= ((y >>> i) & 1) * x;
			}
			return z;
		}

		// UTF-8 bytes - the link is ASCII, but the encoder must not care
		var bytes = [];
		var utf = unescape(encodeURIComponent(text));
		for (var b = 0; b < utf.length; b++) { bytes.push(utf.charCodeAt(b)); }

		// smallest version at medium correction, then as much correction as still fits
		var ver, ecl = 1, used;
		for (ver = 1; ; ver++) {
			if (ver > 40) { return null; }
			used = 4 + (ver < 10 ? 8 : 16) + bytes.length * 8;
			if (used <= dataCodewords(ver, ecl) * 8) { break; }
		}
		for (var e = 2; e <= 3; e++) {
			if (used <= dataCodewords(ver, e) * 8) { ecl = e; }
		}

		// data bits
		var bits = [];
		function put(val, len) { for (var i = len - 1; i >= 0; i--) { bits.push((val >>> i) & 1); } }
		put(4, 4);
		put(bytes.length, ver < 10 ? 8 : 16);
		for (var k = 0; k < bytes.length; k++) { put(bytes[k], 8); }
		var capacity = dataCodewords(ver, ecl) * 8;
		put(0, Math.min(4, capacity - bits.length));
		put(0, (8 - bits.length % 8) % 8);
		for (var pad = 0xEC; bits.length < capacity; pad ^= 0xEC ^ 0x11) { put(pad, 8); }
		var data = [];
		for (var d = 0; d < bits.length; d += 8) {
			var v = 0;
			for (var j = 0; j < 8; j++) { v = (v << 1) | bits[d + j]; }
			data.push(v);
		}

		// error correction, split into blocks and interleaved
		var numBlocks = BLOCKS[ecl][ver], eccLen = ECC[ecl][ver];
		var rawCodewords = Math.floor(rawModules(ver) / 8);
		var numShort = numBlocks - rawCodewords % numBlocks;
		var shortLen = Math.floor(rawCodewords / numBlocks);
		var divisor = [];
		for (var q = 0; q < eccLen - 1; q++) { divisor.push(0); }
		divisor.push(1);
		for (var root = 1, r = 0; r < eccLen; r++) {
			for (var s = 0; s < divisor.length; s++) {
				divisor[s] = gfMul(divisor[s], root);
				if (s + 1 < divisor.length) { divisor[s] ^= divisor[s + 1]; }
			}
			root = gfMul(root, 0x02);
		}
		var blocks = [];
		for (var bi = 0, at = 0; bi < numBlocks; bi++) {
			var chunk = data.slice(at, at + shortLen - eccLen + (bi < numShort ? 0 : 1));
			at += chunk.length;
			var rem = divisor.map(function () { return 0; });
			for (var c = 0; c < chunk.length; c++) {
				var factor = chunk[c] ^ rem.shift();
				rem.push(0);
				for (var t = 0; t < divisor.length; t++) { rem[t] ^= gfMul(divisor[t], factor); }
			}
			if (bi < numShort) { chunk.push(0); }
			blocks.push(chunk.concat(rem));
		}
		var codewords = [];
		for (var i2 = 0; i2 < blocks[0].length; i2++) {
			for (var j2 = 0; j2 < blocks.length; j2++) {
				if (i2 !== shortLen - eccLen || j2 >= numShort) { codewords.push(blocks[j2][i2]); }
			}
		}

		// the grid
		var size = ver * 4 + 17;
		var mod = [], fixed = [];
		for (var y0 = 0; y0 < size; y0++) {
			mod.push(new Array(size).fill(false));
			fixed.push(new Array(size).fill(false));
		}
		function setF(x, y, dark) { mod[y][x] = dark; fixed[y][x] = true; }

		for (var i3 = 0; i3 < size; i3++) { setF(6, i3, i3 % 2 === 0); setF(i3, 6, i3 % 2 === 0); }
		function finder(cx, cy) {
			for (var dy = -4; dy <= 4; dy++) {
				for (var dx = -4; dx <= 4; dx++) {
					var dist = Math.max(Math.abs(dx), Math.abs(dy)), x = cx + dx, y = cy + dy;
					if (x >= 0 && x < size && y >= 0 && y < size) { setF(x, y, dist !== 2 && dist !== 4); }
				}
			}
		}
		finder(3, 3); finder(size - 4, 3); finder(3, size - 4);
		if (ver > 1) {
			var na = Math.floor(ver / 7) + 2;
			var step = Math.floor((ver * 8 + na * 3 + 5) / (na * 4 - 4)) * 2;
			var pos = [6];
			for (var p = size - 7; pos.length < na; p -= step) { pos.splice(1, 0, p); }
			for (var ai = 0; ai < na; ai++) {
				for (var aj = 0; aj < na; aj++) {
					if ((ai === 0 && aj === 0) || (ai === 0 && aj === na - 1) || (ai === na - 1 && aj === 0)) { continue; }
					for (var ey = -2; ey <= 2; ey++) {
						for (var ex = -2; ex <= 2; ex++) {
							setF(pos[ai] + ex, pos[aj] + ey, Math.max(Math.abs(ex), Math.abs(ey)) !== 1);
						}
					}
				}
			}
		}
		function formatBits(mask) {
			var val = FORMAT[ecl] << 3 | mask, rm = val;
			for (var i = 0; i < 10; i++) { rm = (rm << 1) ^ ((rm >>> 9) * 0x537); }
			var fb = (val << 10 | rm) ^ 0x5412;
			for (var i4 = 0; i4 <= 5; i4++) { setF(8, i4, bit(fb, i4)); }
			setF(8, 7, bit(fb, 6)); setF(8, 8, bit(fb, 7)); setF(7, 8, bit(fb, 8));
			for (var i5 = 9; i5 < 15; i5++) { setF(14 - i5, 8, bit(fb, i5)); }
			for (var i6 = 0; i6 < 8; i6++) { setF(size - 1 - i6, 8, bit(fb, i6)); }
			for (var i7 = 8; i7 < 15; i7++) { setF(8, size - 15 + i7, bit(fb, i7)); }
			setF(8, size - 8, true);
		}
		formatBits(0);
		if (ver >= 7) {
			var vr = ver;
			for (var vi = 0; vi < 12; vi++) { vr = (vr << 1) ^ ((vr >>> 11) * 0x1F25); }
			var vb = ver << 12 | vr;
			for (var vk = 0; vk < 18; vk++) {
				var va = size - 11 + vk % 3, vbb = Math.floor(vk / 3);
				setF(va, vbb, bit(vb, vk)); setF(vbb, va, bit(vb, vk));
			}
		}

		// codewords in the zigzag
		for (var right = size - 1, n = 0; right >= 1; right -= 2) {
			if (right === 6) { right = 5; }
			for (var vert = 0; vert < size; vert++) {
				for (var jj = 0; jj < 2; jj++) {
					var x = right - jj, up = ((right + 1) & 2) === 0, y = up ? size - 1 - vert : vert;
					if (!fixed[y][x] && n < codewords.length * 8) {
						mod[y][x] = bit(codewords[n >>> 3], 7 - (n & 7));
						n++;
					}
				}
			}
		}

		function applyMask(m) {
			for (var y = 0; y < size; y++) {
				for (var x = 0; x < size; x++) {
					var inv;
					switch (m) {
						case 0: inv = (x + y) % 2 === 0; break;
						case 1: inv = y % 2 === 0; break;
						case 2: inv = x % 3 === 0; break;
						case 3: inv = (x + y) % 3 === 0; break;
						case 4: inv = (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0; break;
						case 5: inv = x * y % 2 + x * y % 3 === 0; break;
						case 6: inv = (x * y % 2 + x * y % 3) % 2 === 0; break;
						default: inv = ((x + y) % 2 + x * y % 3) % 2 === 0;
					}
					if (!fixed[y][x] && inv) { mod[y][x] = !mod[y][x]; }
				}
			}
		}

		function penalty() {
			var score = 0;
			function addHistory(len, h) { if (h[0] === 0) { len += size; } h.pop(); h.unshift(len); }
			function countPatterns(h) {
				var m = h[1], core = m > 0 && h[2] === m && h[3] === m * 3 && h[4] === m && h[5] === m;
				return (core && h[0] >= m * 4 && h[6] >= m ? 1 : 0) + (core && h[6] >= m * 4 && h[0] >= m ? 1 : 0);
			}
			function line(get) {
				var color = false, run = 0, h = [0, 0, 0, 0, 0, 0, 0];
				for (var i = 0; i < size; i++) {
					if (get(i) === color) {
						run++;
						if (run === 5) { score += 3; } else if (run > 5) { score++; }
					} else {
						addHistory(run, h);
						if (!color) { score += countPatterns(h) * 40; }
						color = get(i);
						run = 1;
					}
				}
				if (color) { addHistory(run, h); run = 0; }
				run += size;
				addHistory(run, h);
				score += countPatterns(h) * 40;
			}
			for (var a = 0; a < size; a++) {
				line(function (i) { return mod[a][i]; });
				line(function (i) { return mod[i][a]; });
			}
			var darkCount = 0;
			for (var y = 0; y < size; y++) {
				for (var x = 0; x < size; x++) {
					if (mod[y][x]) { darkCount++; }
					if (y < size - 1 && x < size - 1) {
						var cc = mod[y][x];
						if (cc === mod[y][x + 1] && cc === mod[y + 1][x] && cc === mod[y + 1][x + 1]) { score += 3; }
					}
				}
			}
			var total = size * size;
			score += (Math.ceil(Math.abs(darkCount * 20 - total * 10) / total) - 1) * 10;
			return score;
		}

		var best = 0, least = Infinity;
		for (var mk = 0; mk < 8; mk++) {
			applyMask(mk);
			formatBits(mk);
			var sc = penalty();
			if (sc < least) { least = sc; best = mk; }
			applyMask(mk);
		}
		applyMask(best);
		formatBits(best);

		return { size: size, dark: function (x, y) { return mod[y][x]; } };
	}

	function drawLocalQr(canvas, link) {
		var qr = dsQrEncode(link);
		if (!qr) { return false; }
		var quiet = 4, scale = Math.max(4, Math.floor(1000 / (qr.size + quiet * 2)));
		var dim = (qr.size + quiet * 2) * scale;
		canvas.width = dim;
		canvas.height = dim;
		var ctx = canvas.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, dim, dim);
		ctx.fillStyle = '#111827';
		for (var y = 0; y < qr.size; y++) {
			for (var x = 0; x < qr.size; x++) {
				if (qr.dark(x, y)) { ctx.fillRect((x + quiet) * scale, (y + quiet) * scale, scale, scale); }
			}
		}
		return true;
	}
{/literal}
