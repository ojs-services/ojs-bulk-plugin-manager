{**
 * plugins/generic/bulkPluginManager/bulkPluginManager.tpl
 *
 * Bulk Plugin Manager page (OJS 3.4 / 3.5). Rendered client-side from
 * BPM_CONFIG. The styles (bulkPluginManager.css, added to the page head by the
 * handler) and the script sit in the plugin's root folder, so the page keeps
 * working on servers that drop files from sub-folders on upload.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="bpm" id="bpmApp">
<div class="bpm-head">
	<div>
		<h1 data-t="title"></h1>
		<p class="bpm-sub"><span data-t="version"></span> {$bpmVersion|escape} · OJS <span id="bpmOjs"></span></p>
	</div>
	<div class="bpm-lang" role="group" data-ta="language">
		<button type="button" data-lang="en">EN</button>
		<button type="button" data-lang="tr">TR</button>
	</div>
</div>
<div id="bpmSelf"></div>
<div class="bpm-box"><p style="margin:0" data-t="intro"></p></div>
<div class="bpm-tools">
	<input type="search" id="bpmFilter" data-tp="filter" data-ta="filter">
	<label><input type="checkbox" id="bpmOnlyProblems"> <span data-t="onlyProblems"></span></label>
</div>
<div class="bpm-scroll"><table id="bpmPlugins" aria-live="polite"></table></div>
<div class="bpm-result" id="bpmResult"></div>
<h2 class="bpm-section" data-t="osTitle"></h2>
<div class="bpm-box"><p style="margin:0" data-t="osIntro"></p></div>
<div class="bpm-tools"><button type="button" class="bpm-btn" id="bpmLoadCatalog" data-t="osLoad"></button></div>
<div class="bpm-scroll"><table id="bpmCatalog" aria-live="polite"></table></div>
<div class="bpm-result" id="bpmInstallResult" aria-live="polite"></div>
<script>var BPM_CONFIG = {$bpmConfig};</script>
{literal}
<script>
(function () {
	var C = window.BPM_CONFIG || {};
	var T = {
		en: {
			title: 'Bulk Plugin Manager', version: 'Version',
			intro: 'Diagnose checks one installed plugin against its ojs-services package. It downloads the package, extracts it and copies it file by file into temporary folders only (the system temp folder and OJS\'s cache folder), compares every stage with the package\'s own file list (count and size), retries missing files once, reads the installed plugin folder without changing it, and deletes the temporary folders. Nothing under plugins/ is written.',
			filter: 'Filter plugins', language: 'Language', onlyProblems: 'Only plugins with folder problems',
			plugin: 'Plugin', category: 'Category', installed: 'Installed', folder: 'Folder', action: '',
			diagnose: 'Diagnose', running: 'Running…', loading: 'Loading…',
			folderOk: 'OK', folderMissing: 'folder missing', noVersionXml: 'version.xml missing', noClass: 'class file missing', legacy33: 'OJS 3.3 code — cannot load here',
			selfOk: 'All {n} files of Bulk Plugin Manager are present and unchanged.',
			selfBad: 'Bulk Plugin Manager itself is incomplete: {m} missing, {c} changed. The server may have dropped files when the package was uploaded.',
			selfNone: 'Bulk Plugin Manager could not check its own files: {e}.',
			resultFor: 'Diagnostic result', package: 'Package', pkgVersion: 'Package version', same: 'same as installed', notSame: 'installed version not found; newest package used',
			stage: 'Stage', step: 'Step', location: 'Location', expected: 'Expected', present: 'Present', missing: 'Missing', size: 'Size differs', result: 'Result',
			s_extract: 'extract', s_copy: 'copy', s_retry: 'retry once', s_installed: 'installed folder (read only)', s_restore: 'write back previous version', s_restoreRetry: 'write back, retry once',
			ok: 'complete', bad: 'incomplete', skipped: 'skipped',
			missingFiles: 'Missing or different files', perFolder: 'Missing or different files by folder', folderCol: 'Folder',
			verdict: 'What this means', download: 'Download report', error: 'Error',
			v_installedOk: 'The installed plugin folder has every file of the package.',
			v_installedBad: 'The installed plugin folder differs from the package: {m} file(s) missing, {c} file(s) with a different size (list below).',
			v_allOk: 'Extracting and copying worked completely on this server: no file was lost in any stage.',
			v_retryFixes: 'Files were lost while copying ({where}), and copying them once more fixed it. Installing with a check-and-retry step would avoid the loss.',
			v_copyLoss: 'Files are lost while copying ({where}) and a second copy does not help.',
			v_extractLoss: 'Files are already lost while extracting the package into the temporary folder.',
			v_fsOnly: 'The loss happens only on the file system of the OJS folder, not in the system temp folder.',
			osTitle: 'Install or update ojs-services plugins',
			osIntro: 'Install and update use the package built for this OJS version. Before the plugin folder changes, the current version is backed up (ZIP) together with its database version record. The new files are copied one by one, every copy is checked and missing files are copied once more. If a file is still missing, OJS cannot run the plugin\'s installation step, or the plugin does not load, the previous version and its version record are restored automatically.',
			osLoad: 'Load the list', osReload: 'Reload the list', available: 'Available', repo: 'Repository',
			installNow: 'Install', updateNow: 'Update', upToDate: 'up to date', notInstalled: 'not installed', selfNote: 'update it from the OJS plugin page',
			confirmInstall: 'Install {p} {v}?', confirmUpdate: 'Update {p} from {from} to {v}? The current version is backed up first and restored automatically if anything fails.',
			installing: 'Working…', instOk: 'Done', instFail: 'Not completed',
			backup: 'Backup', smoke: 'Load test', smoke_passed: 'passed', smoke_failed: 'failed', smoke_skipped: 'skipped (no command-line PHP on this server; logged)',
			repair: 'Repair', removedOld: 'Old files removed',
			confirmRepair: 'Repair {p} {v}? Its files are rewritten from the package of the installed version. The current folder is backed up first and restored automatically if anything fails.',
			e_noChecksum: 'The package has no checksum to verify, so it is not installed. Nothing was changed.',
			e_checksumMismatch: 'Package checksum mismatch. Nothing was changed.',
			e_untrustedRedirect: 'The download was redirected to an untrusted address. Nothing was changed.',
			e_badUrl: 'Only ojs-services release packages are downloaded. Nothing was changed.'
		},
		tr: {
			title: 'Toplu Eklenti Yöneticisi', version: 'Sürüm',
			intro: 'Tanı, kurulu bir eklentiyi ojs-services paketiyle karşılaştırır. Paketi indirir, açar ve dosya dosya yalnız geçici klasörlere kopyalar (sistemin geçici klasörü ve OJS\'in cache klasörü). Her aşamayı paketin kendi dosya listesiyle (sayı ve boyut) karşılaştırır, eksik dosyaları bir kez daha dener, kurulu eklenti klasörünü değiştirmeden okur ve geçici klasörleri siler. plugins/ altına hiçbir şey yazılmaz.',
			filter: 'Eklentilerde ara', language: 'Dil', onlyProblems: 'Yalnız klasör sorunu olanlar',
			plugin: 'Eklenti', category: 'Kategori', installed: 'Kurulu', folder: 'Klasör', action: '',
			diagnose: 'Tanıla', running: 'Çalışıyor…', loading: 'Yükleniyor…',
			folderOk: 'Tamam', folderMissing: 'klasör yok', noVersionXml: 'version.xml yok', noClass: 'sınıf dosyası yok', legacy33: 'OJS 3.3 kodu — burada yüklenemez',
			selfOk: 'Toplu Eklenti Yöneticisi\'nin {n} dosyasının hepsi yerinde ve değişmemiş.',
			selfBad: 'Toplu Eklenti Yöneticisi\'nin kendisi eksik: {m} dosya yok, {c} dosya değişmiş. Sunucu, paket yüklenirken dosya kaybetmiş olabilir.',
			selfNone: 'Toplu Eklenti Yöneticisi kendi dosyalarını denetleyemedi: {e}.',
			resultFor: 'Tanı sonucu', package: 'Paket', pkgVersion: 'Paket sürümü', same: 'kurulu sürümle aynı', notSame: 'kurulu sürümün paketi bulunamadı; en yeni paket kullanıldı',
			stage: 'Aşama', step: 'Adım', location: 'Yer', expected: 'Beklenen', present: 'Var', missing: 'Eksik', size: 'Boyut farklı', result: 'Sonuç',
			s_extract: 'açma', s_copy: 'kopyalama', s_retry: 'bir kez daha deneme', s_installed: 'kurulu klasör (yalnız okuma)', s_restore: 'önceki sürümü geri yazma', s_restoreRetry: 'geri yazma, bir kez daha deneme',
			ok: 'tam', bad: 'eksik', skipped: 'atlandı',
			missingFiles: 'Eksik ya da farklı dosyalar', perFolder: 'Klasöre göre eksik ya da farklı dosyalar', folderCol: 'Klasör',
			verdict: 'Bunun anlamı', download: 'Raporu indir', error: 'Hata',
			v_installedOk: 'Kurulu eklenti klasöründe paketin bütün dosyaları var.',
			v_installedBad: 'Kurulu eklenti klasörü paketten farklı: {m} dosya eksik, {c} dosyanın boyutu farklı (liste aşağıda).',
			v_allOk: 'Bu sunucuda açma ve kopyalama tam çalıştı: hiçbir aşamada dosya kaybolmadı.',
			v_retryFixes: 'Kopyalarken dosya kayboldu ({where}); bir kez daha kopyalamak sorunu çözdü. Denetleyip yeniden deneyen bir kurulum bu kaybı önler.',
			v_copyLoss: 'Kopyalarken dosya kayboluyor ({where}) ve ikinci kopya da işe yaramıyor.',
			v_extractLoss: 'Dosyalar, paket geçici klasöre açılırken kayboluyor.',
			v_fsOnly: 'Kayıp yalnız OJS klasörünün dosya sisteminde oluyor, sistemin geçici klasöründe olmuyor.',
			osTitle: 'ojs-services eklentilerini kur ya da güncelle',
			osIntro: 'Kurulum ve güncelleme, bu OJS sürümü için hazırlanmış paketi kullanır. Eklenti klasörü değişmeden önce mevcut sürüm, veritabanındaki sürüm kaydıyla birlikte yedeklenir (ZIP). Yeni dosyalar tek tek kopyalanır, her kopya denetlenir, eksik dosyalar bir kez daha kopyalanır. Hâlâ eksik dosya varsa, OJS eklentinin kurulum adımını çalıştıramazsa ya da eklenti yüklenemezse önceki sürüm ve sürüm kaydı kendiliğinden geri gelir.',
			osLoad: 'Listeyi yükle', osReload: 'Listeyi yenile', available: 'Mevcut', repo: 'Depo',
			installNow: 'Kur', updateNow: 'Güncelle', upToDate: 'güncel', notInstalled: 'kurulu değil', selfNote: 'OJS eklenti sayfasından güncelleyin',
			confirmInstall: '{p} {v} kurulsun mu?', confirmUpdate: '{p}, {from} sürümünden {v} sürümüne güncellensin mi? Mevcut sürüm önce yedeklenir; bir şey ters giderse kendiliğinden geri gelir.',
			installing: 'Çalışıyor…', instOk: 'Tamamlandı', instFail: 'Tamamlanmadı',
			backup: 'Yedek', smoke: 'Yükleme testi', smoke_passed: 'geçti', smoke_failed: 'başarısız', smoke_skipped: 'atlandı (bu sunucuda komut satırı PHP yok; günlüğe yazıldı)',
			repair: 'Onar', removedOld: 'Silinen eski dosya',
			confirmRepair: '{p} {v} onarılsın mı? Dosyaları, kurulu sürümün paketinden yeniden yazılır. Mevcut klasör önce yedeklenir; bir şey ters giderse kendiliğinden geri gelir.',
			e_noChecksum: 'Paketin doğrulanacak sağlama değeri yok, bu yüzden kurulmadı. Hiçbir şey değişmedi.',
			e_checksumMismatch: 'Paketin sağlama değeri tutmuyor. Hiçbir şey değişmedi.',
			e_untrustedRedirect: 'İndirme güvenilmeyen bir adrese yönlendirildi. Hiçbir şey değişmedi.',
			e_badUrl: 'Yalnız ojs-services sürüm paketleri indirilir. Hiçbir şey değişmedi.'
		}
	};
	var lang = (function () { try { var s = localStorage.getItem('bpmLang'); if (s === 'en' || s === 'tr') return s; } catch (e) {} return C.locale === 'tr' ? 'tr' : 'en'; })();
	var plugins = [], lastResult = null;

	function t(k, v) { var s = (T[lang] && T[lang][k]) || T.en[k] || k; if (v) Object.keys(v).forEach(function (n) { s = s.split('{' + n + '}').join(v[n]); }); return s; }
	// Server message, or its translation when the server sent a known reason code
	function msg(r) { return r && r.code && T.en['e_' + r.code] ? t('e_' + r.code) : ((r && r.message) || ''); }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function $(id) { return document.getElementById(id); }

	function applyStatic() {
		document.querySelectorAll('#bpmApp [data-t]').forEach(function (el) { el.textContent = t(el.getAttribute('data-t')); });
		document.querySelectorAll('#bpmApp [data-tp]').forEach(function (el) { el.setAttribute('placeholder', t(el.getAttribute('data-tp'))); });
		document.querySelectorAll('#bpmApp [data-ta]').forEach(function (el) { el.setAttribute('aria-label', t(el.getAttribute('data-ta'))); });
		document.querySelectorAll('#bpmApp [data-lang]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-lang') === lang ? 'true' : 'false'); });
		$('bpmOjs').textContent = C.ojsVersion || '';
	}

	function renderSelf() {
		var s = C.selfCheck || {}, box = $('bpmSelf');
		if (s.error) { box.innerHTML = '<div class="bpm-box bpm-warn">' + esc(t('selfNone', { e: s.error })) + '</div>'; return; }
		if (s.ok) { box.innerHTML = '<div class="bpm-box bpm-ok">' + esc(t('selfOk', { n: s.checked })) + '</div>'; return; }
		var list = (s.missing || []).concat(s.changed || []);
		box.innerHTML = '<div class="bpm-box bpm-bad">' + esc(t('selfBad', { m: (s.missing || []).length, c: (s.changed || []).length }))
			+ '<ul class="bpm-files">' + list.map(function (f) { return '<li>' + esc(f) + '</li>'; }).join('') + '</ul></div>';
	}

	function folderState(p) {
		if (!p.dirExists) return ['bad', t('folderMissing')];
		if (p.legacy33) return ['bad', t('legacy33')];
		if (!p.hasClassFile) return ['bad', t('noClass')];
		if (!p.hasVersionXml) return ['warn', t('noVersionXml')];
		return ['ok', t('folderOk')];
	}

	function renderPlugins() {
		var q = ($('bpmFilter').value || '').toLowerCase(), only = $('bpmOnlyProblems').checked;
		var rows = plugins.filter(function (p) {
			if (only && folderState(p)[0] === 'ok') return false;
			return !q || (p.product + ' ' + p.category).toLowerCase().indexOf(q) !== -1;
		});
		var h = '<thead><tr><th>' + esc(t('plugin')) + '</th><th>' + esc(t('category')) + '</th><th>' + esc(t('installed')) + '</th><th>' + esc(t('folder')) + '</th><th></th></tr></thead><tbody>';
		rows.forEach(function (p) {
			var st = folderState(p);
			h += '<tr><td>' + esc(p.product) + '</td><td>' + esc(p.category) + '</td><td>' + esc(p.version) + '</td>'
				+ '<td><span class="bpm-tag ' + st[0] + '">' + esc(st[1]) + '</span></td>'
				+ '<td><button type="button" class="bpm-btn" data-cat="' + esc(p.category) + '" data-prod="' + esc(p.product) + '">' + esc(t('diagnose')) + '</button>'
				+ (C.isSiteAdmin && inCatalog(p.product) ? ' <button type="button" class="bpm-btn bpm-secondary" data-repair-cat="' + esc(p.category) + '" data-repair-prod="' + esc(p.product) + '" data-repair-ver="' + esc(p.version) + '">' + esc(t('repair')) + '</button>' : '')
				+ '</td></tr>';
		});
		$('bpmPlugins').innerHTML = h + '</tbody>';
	}

	function stageLabel(s) {
		var step = { extract: t('s_extract'), copy: t('s_copy'), retry: t('s_retry'), installed: t('s_installed'), restore: t('s_restore'), restoreRetry: t('s_restoreRetry') }[s.step] || s.step;
		return step;
	}

	function verdict(r) {
		var out = [], st = {};
		(r.stages || []).forEach(function (s) { st[s.id] = s; });
		if (st.I) out.push(st.I.ok ? t('v_installedOk') : t('v_installedBad', { m: (st.I.missing || []).length, c: (st.I.sizeMismatch || []).length }));
		if (st.A && !st.A.ok) { out.push(t('v_extractLoss')); return out; }
		var lossAt = [], fixed = true, anyLoss = false;
		['1', '2'].forEach(function (n) {
			var b = st['B' + n], c = st['C' + n];
			if (!b || b.skipped) return;
			if (!b.ok) { anyLoss = true; lossAt.push(b.location); if (!c || !c.ok) fixed = false; }
		});
		if (!anyLoss) out.push(t('v_allOk'));
		else out.push(t(fixed ? 'v_retryFixes' : 'v_copyLoss', { where: lossAt.join(', ') }));
		if (st.B1 && st.B2 && !st.B1.skipped && !st.B2.skipped && st.B1.ok && !st.B2.ok) out.push(t('v_fsOnly'));
		return out;
	}

	function byFolder(paths) {
		var g = {};
		paths.forEach(function (p) { var i = p.lastIndexOf('/'), d = i === -1 ? '.' : p.slice(0, i); (g[d] = g[d] || []).push(p.slice(i + 1)); });
		return g;
	}

	function renderResult(r) {
		var box = $('bpmResult');
		if (!r) { box.innerHTML = ''; return; }
		if (r.status !== 'ok') { box.innerHTML = '<div class="bpm-box bpm-bad"><strong>' + esc(t('error')) + ':</strong> ' + esc(msg(r)) + '</div>'; return; }
		var h = '<h2>' + esc(t('resultFor')) + ': ' + esc(r.plugin.product) + '</h2>';
		h += '<dl class="bpm-meta"><dt>' + esc(t('package')) + '</dt><dd>' + esc(r.package.asset) + ' (' + esc(r.package.repo) + ', ' + esc(r.package.tag) + ')</dd>'
			+ '<dt>' + esc(t('pkgVersion')) + '</dt><dd>' + esc(r.package.version) + ' — ' + esc(r.package.sameAsInstalled ? t('same') : t('notSame')) + '</dd>'
			+ '<dt>SHA-256</dt><dd>' + esc(r.package.sha256) + '</dd>'
			+ '<dt>' + esc(t('installed')) + '</dt><dd>' + esc(r.plugin.installedVersion || '-') + '</dd>'
			+ '<dt>Server</dt><dd>OJS ' + esc(r.server.ojs) + ' · PHP ' + esc(r.server.php) + ' · ' + esc(r.server.os) + (r.server.software ? ' · ' + esc(r.server.software) : '') + '</dd></dl>';
		h += '<h3>' + esc(t('verdict')) + '</h3><div class="bpm-box">' + verdict(r).map(function (v) { return '<p style="margin:.2rem 0">' + esc(v) + '</p>'; }).join('') + '</div>';
		h += stagesHtml(r.stages || []);
		h += '<p><button type="button" class="bpm-btn bpm-secondary" id="bpmDownload">' + esc(t('download')) + '</button></p>';
		box.innerHTML = h;
	}

	// Stage table and the missing files of every incomplete stage.
	function stagesHtml(stages) {
		if (!stages.length) return '';
		var h = '<div class="bpm-scroll"><table><thead><tr><th>' + esc(t('stage')) + '</th><th>' + esc(t('step')) + '</th><th>' + esc(t('location')) + '</th><th class="num">' + esc(t('expected')) + '</th><th class="num">' + esc(t('present')) + '</th><th class="num">' + esc(t('missing')) + '</th><th class="num">' + esc(t('size')) + '</th><th>' + esc(t('result')) + '</th></tr></thead><tbody>';
		stages.forEach(function (s) {
			var res = s.skipped ? ['warn', t('skipped')] : (s.ok ? ['ok', t('ok')] : ['bad', t('bad')]);
			h += '<tr><td>' + esc(s.id) + '</td><td>' + esc(stageLabel(s)) + '</td><td>' + esc(s.location) + (s.error ? '<br><small>' + esc(s.error) + '</small>' : '') + '</td>'
				+ '<td class="num">' + esc(s.expected != null ? s.expected : '') + '</td><td class="num">' + esc(s.present != null ? s.present : '') + '</td>'
				+ '<td class="num">' + esc(s.missing ? s.missing.length : '') + '</td><td class="num">' + esc(s.sizeMismatch ? s.sizeMismatch.length : '') + '</td>'
				+ '<td><span class="bpm-tag ' + res[0] + '">' + esc(res[1]) + '</span></td></tr>';
		});
		h += '</tbody></table></div>';
		stages.forEach(function (s) {
			var paths = (s.missing || []).concat((s.sizeMismatch || []).map(function (m) { return m.path; }));
			if (!paths.length) return;
			var g = byFolder(paths);
			h += '<h3>' + esc(t('perFolder')) + ' — ' + esc(s.id) + ' (' + esc(stageLabel(s)) + ')</h3><div class="bpm-scroll"><table><thead><tr><th>' + esc(t('folderCol')) + '</th><th>' + esc(t('missingFiles')) + '</th></tr></thead><tbody>';
			Object.keys(g).sort().forEach(function (d) { h += '<tr><td>' + esc(d) + '</td><td>' + g[d].map(esc).join('<br>') + '</td></tr>'; });
			h += '</tbody></table></div>';
		});
		return h;
	}

	var catalog = null, lastInstall = null;

	function renderCatalog() {
		var tbl = $('bpmCatalog'), btn = $('bpmLoadCatalog');
		if (btn) btn.textContent = t(catalog ? 'osReload' : 'osLoad');
		if (!catalog) { tbl.innerHTML = ''; return; }
		if (catalog.status !== 'ok') { tbl.innerHTML = '<tbody><tr><td>' + esc(t('error')) + ': ' + esc(catalog.message || '') + '</td></tr></tbody>'; return; }
		var h = '<thead><tr><th>' + esc(t('plugin')) + '</th><th>' + esc(t('repo')) + '</th><th>' + esc(t('installed')) + '</th><th>' + esc(t('available')) + '</th><th></th></tr></thead><tbody>';
		(catalog.plugins || []).forEach(function (p) {
			var act;
			if (p['protected']) act = '<small>' + esc(t('selfNote')) + '</small>';
			else if (p.state === 'current') act = '<span class="bpm-tag ok">' + esc(t('upToDate')) + '</span>';
			else act = '<button type="button" class="bpm-btn" data-repo="' + esc(p.repo) + '" data-product="' + esc(p.product) + '" data-version="' + esc(p.available) + '" data-from="' + esc(p.installed || '') + '">' + esc(t(p.state === 'update' ? 'updateNow' : 'installNow')) + '</button>';
			h += '<tr><td>' + esc(p.product) + (p.description ? '<br><small>' + esc(p.description) + '</small>' : '') + '</td><td>' + esc(p.repo) + '</td><td>' + esc(p.installed || t('notInstalled')) + '</td><td>' + esc(p.available) + (p.line ? ' · ' + esc(p.line) : '') + '</td><td>' + act + '</td></tr>';
		});
		tbl.innerHTML = h + '</tbody>';
	}

	function renderInstall(r) {
		var box = $('bpmInstallResult');
		if (!r) { box.innerHTML = ''; return; }
		var ok = r.status === 'ok';
		var h = '<div class="bpm-box ' + (ok ? 'bpm-ok' : 'bpm-bad') + '"><strong>' + esc(t(ok ? 'instOk' : 'instFail')) + ':</strong> ' + esc((r.product ? r.product + ' — ' : '') + msg(r)) + '</div>';
		var meta = '';
		if (r['package']) meta += '<dt>' + esc(t('package')) + '</dt><dd>' + esc(r['package'].asset) + '</dd><dt>SHA-256</dt><dd>' + esc(r['package'].sha256) + '</dd>';
		if (r.installedVersion) meta += '<dt>' + esc(t('installed')) + '</dt><dd>' + esc(r.installedVersion) + '</dd>';
		if (r.backup) meta += '<dt>' + esc(t('backup')) + '</dt><dd>' + esc(r.backup) + '</dd>';
		if (r.removedOldFiles) meta += '<dt>' + esc(t('removedOld')) + '</dt><dd>' + esc(r.removedOldFiles) + '</dd>';
		if (r.smokeTest) meta += '<dt>' + esc(t('smoke')) + '</dt><dd>' + esc(t('smoke_' + r.smokeTest)) + '</dd>';
		if (meta) h += '<dl class="bpm-meta">' + meta + '</dl>';
		h += stagesHtml(r.stages || []);
		box.innerHTML = h;
	}

	// Repair is offered only for plugins that have an ojs-services package.
	function inCatalog(product) {
		if (!catalog || catalog.status !== 'ok') return false;
		var lp = String(product).toLowerCase();
		return (catalog.plugins || []).some(function (c) { return String(c.product).toLowerCase() === lp; });
	}

	function loadCatalog() {
		var btn = $('bpmLoadCatalog');
		if (btn) { btn.disabled = true; btn.textContent = t('loading'); }
		request('GET', C.urls.catalog, null, function (d) {
			catalog = d;
			var b = $('bpmLoadCatalog'); if (b) b.disabled = false;
			renderCatalog();
			renderPlugins(); // Repair buttons depend on the catalog
		});
	}

	function downloadReport() {
		var r = lastResult; if (!r) return;
		var L = [];
		L.push('Bulk Plugin Manager — integrity diagnostic');
		L.push('Date: ' + new Date().toISOString());
		L.push('Server: OJS ' + r.server.ojs + ', PHP ' + r.server.php + ', ' + r.server.os + (r.server.software ? ', ' + r.server.software : ''));
		L.push('Plugin: ' + r.plugin.category + '/' + r.plugin.product + ' installed ' + (r.plugin.installedVersion || '-'));
		L.push('Package: ' + r.package.asset + ' (' + r.package.repo + ' ' + r.package.tag + ') sha256 ' + r.package.sha256);
		L.push('');
		verdict(r).forEach(function (v) { L.push('* ' + v); });
		L.push('');
		(r.stages || []).forEach(function (s) {
			L.push(s.id + ' ' + s.step + ' @ ' + s.location + ': ' + (s.skipped ? 'skipped' : (s.present + '/' + s.expected + ' present, ' + (s.missing || []).length + ' missing, ' + (s.sizeMismatch || []).length + ' size differs')) + (s.error ? ' — ' + s.error : ''));
			(s.missing || []).forEach(function (m) { L.push('    missing: ' + m); });
			(s.sizeMismatch || []).forEach(function (m) { L.push('    size: ' + m.path + ' expected ' + m.expected + ' got ' + m.actual); });
		});
		var blob = new Blob([L.join('\n') + '\n'], { type: 'text/plain' });
		var a = document.createElement('a');
		a.href = URL.createObjectURL(blob);
		a.download = 'bpm-diagnostic-' + r.plugin.product + '.txt';
		document.body.appendChild(a); a.click(); a.remove();
		setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
	}

	function request(method, url, body, done) {
		var x = new XMLHttpRequest();
		x.open(method, url, true);
		x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
		if (body) x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		x.onreadystatechange = function () {
			if (x.readyState !== 4) return;
			var data = null;
			try { data = JSON.parse(x.responseText); } catch (e) { data = { status: 'error', message: 'HTTP ' + x.status }; }
			done(data);
		};
		x.send(body || null);
	}

	function loadPlugins() {
		$('bpmPlugins').innerHTML = '<tbody><tr><td>' + esc(t('loading')) + '</td></tr></tbody>';
		request('GET', C.urls.plugins, null, function (d) {
			if (!d || d.status !== 'ok') { $('bpmPlugins').innerHTML = '<tbody><tr><td>' + esc(t('error')) + ': ' + esc(d && d.message) + '</td></tr></tbody>'; return; }
			plugins = d.plugins || [];
			renderPlugins();
		});
	}

	document.addEventListener('click', function (e) {
		if (!e.target.closest) return;
		if (e.target.closest('#bpmDownload')) { downloadReport(); return; }
		if (e.target.closest('#bpmLoadCatalog')) { loadCatalog(); return; }
		var ib = e.target.closest('#bpmCatalog button[data-repo]');
		if (ib) {
			var from = ib.getAttribute('data-from'), prod = ib.getAttribute('data-product'), ver = ib.getAttribute('data-version');
			if (!window.confirm(from ? t('confirmUpdate', { p: prod, from: from, v: ver }) : t('confirmInstall', { p: prod, v: ver }))) return;
			var buttons = document.querySelectorAll('#bpmCatalog button[data-repo], #bpmPlugins button[data-prod], #bpmLoadCatalog');
			buttons.forEach(function (x) { x.disabled = true; });
			ib.textContent = t('installing');
			renderInstall(null);
			var ibody = 'csrfToken=' + encodeURIComponent(C.csrfToken) + '&repo=' + encodeURIComponent(ib.getAttribute('data-repo')) + '&product=' + encodeURIComponent(prod);
			request('POST', C.urls.install, ibody, function (d) {
				lastInstall = d;
				buttons.forEach(function (x) { x.disabled = false; });
				renderInstall(d);
				loadPlugins();
				loadCatalog();
				$('bpmInstallResult').scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
			return;
		}
		var rb = e.target.closest('#bpmPlugins button[data-repair-prod]');
		if (rb) {
			var rprod = rb.getAttribute('data-repair-prod');
			if (!window.confirm(t('confirmRepair', { p: rprod, v: rb.getAttribute('data-repair-ver') }))) return;
			var rbuttons = document.querySelectorAll('#bpmCatalog button[data-repo], #bpmPlugins button, #bpmLoadCatalog');
			rbuttons.forEach(function (x) { x.disabled = true; });
			rb.textContent = t('installing');
			renderInstall(null);
			var rbody = 'csrfToken=' + encodeURIComponent(C.csrfToken) + '&category=' + encodeURIComponent(rb.getAttribute('data-repair-cat')) + '&product=' + encodeURIComponent(rprod);
			request('POST', C.urls.repair, rbody, function (d) {
				lastInstall = d;
				rbuttons.forEach(function (x) { x.disabled = false; });
				renderInstall(d);
				loadPlugins();
				$('bpmInstallResult').scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
			return;
		}
		var b = e.target.closest('#bpmPlugins button[data-prod]');
		if (b) {
			var all = document.querySelectorAll('#bpmPlugins button[data-prod]');
			all.forEach(function (x) { x.disabled = true; });
			b.textContent = t('running');
			$('bpmResult').innerHTML = '';
			var body = 'csrfToken=' + encodeURIComponent(C.csrfToken) + '&category=' + encodeURIComponent(b.getAttribute('data-cat')) + '&product=' + encodeURIComponent(b.getAttribute('data-prod'));
			request('POST', C.urls.diagnose, body, function (d) {
				lastResult = d;
				all.forEach(function (x) { x.disabled = false; x.textContent = t('diagnose'); });
				renderResult(d);
				$('bpmResult').scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
			return;
		}
		var l = e.target.closest('#bpmApp [data-lang]');
		if (l) {
			lang = l.getAttribute('data-lang');
			try { localStorage.setItem('bpmLang', lang); } catch (err) {}
			applyStatic(); renderSelf(); renderPlugins(); renderResult(lastResult); renderCatalog(); renderInstall(lastInstall);
		}
	});
	// The backend mounts the page as a Vue app and replaces these elements,
	// so events are delegated from the document instead of bound to them.
	document.addEventListener('input', function (e) { if (e.target && e.target.id === 'bpmFilter') renderPlugins(); });
	document.addEventListener('change', function (e) { if (e.target && e.target.id === 'bpmOnlyProblems') renderPlugins(); });

	applyStatic(); renderSelf(); loadPlugins();
	// Site administrators see Repair buttons, which need the catalog (cached on the server for an hour).
	if (C.isSiteAdmin) loadCatalog();
})();
</script>
{/literal}
</div>
{/block}
