<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>VR Curved Screen — Sync</title>
    <style>
        html, body { margin: 0; padding: 0; overflow: hidden; background: #000; height: 100%; width: 100%; font-family: sans-serif; }
        #ui { position: fixed; inset: 0; z-index: 10000; display: flex; flex-direction: column; align-items: center; justify-content: center; background: rgba(0,0,0,0.92); color: #fff; gap: 16px; padding: 20px; box-sizing: border-box; }
        #ui button { padding: 16px 32px; font-size: 18px; cursor: pointer; background: #007bff; color: #fff; border: none; border-radius: 8px; }
        #ui input { padding: 12px; font-size: 18px; border-radius: 8px; border: 1px solid #555; background: #222; color: #fff; text-align: center; width: 260px; }
        #ui .hint { font-size: 14px; color: #aaa; max-width: 400px; text-align: center; }
        #status { position: fixed; bottom: 8px; left: 8px; z-index: 9999; color: #0f0; font-size: 12px; font-family: monospace; opacity: 0.7; }
        #pageBar { display: none; position: fixed; bottom: 12px; left: 50%; transform: translateX(-50%); z-index: 9999; gap: 6px; padding: 6px; background: rgba(0,0,0,0.6); border-radius: 10px; }
        #pageBar button { padding: 6px 12px; font-size: 12px; cursor: pointer; background: rgba(60,60,60,0.9); color: #fff; border: 1px solid #555; border-radius: 6px; }
        #pageBar button.active { background: #007bff; border-color: #007bff; }
        #zoomBar { display: none; position: fixed; bottom: 56px; left: 50%; transform: translateX(-50%); z-index: 9999; padding: 6px 12px; background: rgba(0,0,0,0.6); border-radius: 10px; align-items: center; gap: 8px; color: #fff; font-size: 12px; }
        #zoomBar input { width: 160px; }
        #btnCalibHTML { display: none; position: fixed; top: 12px; right: 12px; z-index: 9999; padding: 10px 16px; font-size: 14px; cursor: pointer; background: #28a745; color: #fff; border: none; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.5); }
        #btnStereo { display: none; position: fixed; top: 12px; left: 12px; z-index: 9999; padding: 10px 16px; font-size: 14px; cursor: pointer; background: #6c5ce7; color: #fff; border: none; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.5); }
        #idBadge { display: none; position: fixed; top: 56px; left: 12px; z-index: 9999; color: #0f0; font: 14px monospace; background: rgba(0,0,0,0.7); padding: 6px 10px; border-radius: 6px; }
    </style>
</head>
<body>
    <div id="ui">
        <h2>VR Curved Screen</h2>
        <button id="btnPhone">📱 Я телефон (стерео + гироскоп)</button>
        <button id="btnPC">💻 Я компьютер (управлять мышью)</button>
        <div id="pcPanel" style="display:none; flex-direction: column; gap: 10px; align-items: center;">
            <input id="peerIdInput" placeholder="Введите ID с телефона" />
            <button id="btnConnect">Подключиться</button>
        </div>
        <div class="hint">Телефон: «Я телефон». Компьютер: «Я компьютер» + ID. Мышь с ПК двигает курсор, колесо приближает к нему, кнопка «🎯 Калибровка» на экране — сброс взгляда.</div>
    </div>
    <button id="btnCalibHTML">🎯 Калибровка</button>
    <button id="btnStereo">👓 Стерео: ВКЛ</button>
    <div id="idBadge"></div>
    <div id="pageBar"></div>
    <div id="zoomBar"><label>Приближение:</label><input type="range" id="zoomSlider" min="0" max="100" value="60"></div>
    <div id="status"></div>

    <script src="https://unpkg.com/peerjs@1.5.2/dist/peerjs.min.js"></script>
    <script type="importmap">
    {
        "imports": {
            "three": "https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.module.js"
        }
    }
    </script>

    <script type="module">
        import * as THREE from 'three';

        // ================== НАСТРОЙКИ ==================
        const PAGES = [
            { title: 'Wikipedia', style: 'wiki' },
            { title: 'Three.js',  style: 'three' },
            { title: 'Example',   style: 'simple' },
            { title: 'MDN',       style: 'mdn' }
        ];
        let currentPage = 0;

        const CANVAS_W = 1280, CANVAS_H = 720;
        const SCREEN_RADIUS  = 1800;
        const SCREEN_ARC_DEG = 70;
        const SCREEN_HEIGHT  = 1162;

        const MIN_DIST = 800, MAX_DIST = 2500;
        const IPD = 64;
        const CAMERA_FOV = 90;
        const MAX_PITCH = THREE.MathUtils.degToRad(85);
        const PHONE_SMOOTHING = 22, PC_SMOOTHING = 28;

        const PEER_HOST = 'dustore.ru', PEER_PORT = 443, PEER_PATH = '/';
        const PEER_KEY = 'peerjs', PEER_SECURE = true;
        // ===============================================

        const zoomSlider = document.getElementById('zoomSlider');
        let currentDist = MAX_DIST - 0.6 * (MAX_DIST - MIN_DIST);
        let screenOffsetX = 0, screenOffsetY = 0;

        // ---------- Геометрия ----------
        function buildCurvedGeo(radius, arcRad, height, wSeg, hSeg) {
            const pos = [], nrm = [], uvs = [], idx = [];
            const tStart = -arcRad / 2;
            for (let iy = 0; iy <= hSeg; iy++) {
                const v = iy / hSeg, y = height / 2 - v * height;
                for (let ix = 0; ix <= wSeg; ix++) {
                    const u = ix / wSeg;
                    const t = tStart + u * arcRad;
                    const x = Math.sin(t) * radius;
                    const z = radius * (1 - Math.cos(t));
                    pos.push(x, y, z);
                    nrm.push(-Math.sin(t), 0, Math.cos(t));
                    uvs.push(u, v);
                }
            }
            for (let iy = 0; iy < hSeg; iy++)
                for (let ix = 0; ix < wSeg; ix++) {
                    const a = iy * (wSeg + 1) + ix;
                    const b = a + 1, c = a + (wSeg + 1), d = c + 1;
                    idx.push(a, c, b, b, c, d);
                }
            const g = new THREE.BufferGeometry();
            g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
            g.setAttribute('normal',   new THREE.Float32BufferAttribute(nrm, 3));
            g.setAttribute('uv',       new THREE.Float32BufferAttribute(uvs, 2));
            g.setIndex(idx);
            return g;
        }

        const arcRad = THREE.MathUtils.degToRad(SCREEN_ARC_DEG);
        const screenGeo = buildCurvedGeo(SCREEN_RADIUS, arcRad, SCREEN_HEIGHT, 48, 4);

        // ---------- Canvas (общий «сайт») ----------
        const screenCanvas  = document.createElement('canvas');
        screenCanvas.width  = CANVAS_W; screenCanvas.height = CANVAS_H;
        const ctx = screenCanvas.getContext('2d');
        const staticCanvas  = document.createElement('canvas');
        staticCanvas.width  = CANVAS_W; staticCanvas.height = CANVAS_H;
        const sctx = staticCanvas.getContext('2d');

        // ---------- Кнопка калибровки на canvas ----------
        const CALIB_BTN = { x: 1080, y: 20, w: 180, h: 60 }; // px на canvas
        const CALIB_UV = {
            x: CALIB_BTN.x / CANVAS_W,
            y: CALIB_BTN.y / CANVAS_H,
            w: CALIB_BTN.w / CANVAS_W,
            h: CALIB_BTN.h / CANVAS_H
        };

        function wrapText(c, text, x, y, maxWidth, lineHeight) {
            const words = text.split(' '); let line = '', cy = y;
            for (const w of words) {
                const test = line + w + ' ';
                if (c.measureText(test).width > maxWidth && line) {
                    c.fillText(line, x, cy); line = w + ' '; cy += lineHeight;
                } else line = test;
            }
            c.fillText(line, x, cy);
        }

        function drawNavBar(c, activeIdx, W, H) {
            const navH = H * 0.1, navY = H - navH;
            c.fillStyle = 'rgba(0,0,0,0.65)'; c.fillRect(0, navY, W, navH);
            const tabW = W / PAGES.length;
            for (let i = 0; i < PAGES.length; i++) {
                const x = i * tabW;
                if (i === activeIdx) {
                    c.fillStyle = 'rgba(80,150,220,0.35)';
                    c.fillRect(x + 8, navY + 8, tabW - 16, navH - 16);
                }
                c.fillStyle = i === activeIdx ? '#6ba3d6' : '#aaa';
                c.font = 'bold 26px sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle';
                c.fillText(PAGES[i].title, x + tabW / 2, navY + navH / 2);
            }
            c.textAlign = 'start'; c.textBaseline = 'alphabetic';
        }

        function drawCalibBtn(c) {
            c.fillStyle = 'rgba(40,167,69,0.92)';
            c.fillRect(CALIB_BTN.x, CALIB_BTN.y, CALIB_BTN.w, CALIB_BTN.h);
            c.strokeStyle = '#fff'; c.lineWidth = 2;
            c.strokeRect(CALIB_BTN.x, CALIB_BTN.y, CALIB_BTN.w, CALIB_BTN.h);
            c.fillStyle = '#fff'; c.font = 'bold 22px sans-serif';
            c.textAlign = 'center'; c.textBaseline = 'middle';
            c.fillText('Калибровка', CALIB_BTN.x + CALIB_BTN.w/2, CALIB_BTN.y + CALIB_BTN.h/2);
            c.textAlign = 'start'; c.textBaseline = 'alphabetic';
        }

        function drawWikipedia(c, W, H) {
            c.fillStyle = '#0a1520'; c.fillRect(0, 0, W, H);
            c.fillStyle = 'rgba(107,163,214,0.08)'; c.fillRect(0, 0, W, 130);
            c.fillStyle = '#fff'; c.font = 'bold 84px Georgia, serif';
            c.fillText('W', 40, 100);
            c.font = 'bold 40px Georgia, serif'; c.fillText('WIKIPEDIA', 150, 76);
            c.font = '20px Georgia, serif'; c.fillStyle = 'rgba(232,238,245,0.7)';
            c.fillText('The Free Encyclopedia', 150, 104);
            c.strokeStyle = 'rgba(255,255,255,0.15)'; c.lineWidth = 1;
            c.beginPath(); c.moveTo(40, 155); c.lineTo(W - 40, 155); c.stroke();
            c.fillStyle = '#e8eef5'; c.font = 'italic 58px Georgia, serif';
            c.fillText('Virtual reality', 40, 240);
            c.font = '20px Georgia, serif'; c.fillStyle = 'rgba(232,238,245,0.85)';
            wrapText(c, 'Virtual reality (VR) is a simulated experience that employs pose tracking and 3D near-eye displays to give the user an immersive feel of a virtual world.', 40, 290, W - 80, 32);
            c.fillStyle = '#6ba3d6'; c.font = '20px Georgia, serif';
            c.fillText('See also: Augmented reality', 40, 450);
            c.fillText('Related: Virtual world, Metaverse', 40, 480);
        }
        function drawThree(c, W, H) {
            c.fillStyle = '#000'; c.fillRect(0, 0, W, H);
            c.strokeStyle = 'rgba(0,255,136,0.08)'; c.lineWidth = 1;
            for (let x = 0; x < W; x += 60) { c.beginPath(); c.moveTo(x, 0); c.lineTo(x, H); c.stroke(); }
            for (let y = 0; y < H; y += 60) { c.beginPath(); c.moveTo(0, y); c.lineTo(W, y); c.stroke(); }
            c.fillStyle = '#00ff88'; c.font = 'bold 96px monospace';
            c.fillText('THREE.JS', 40, 170);
            c.fillStyle = '#fff'; c.font = '28px monospace';
            c.fillText('JavaScript 3D Library', 40, 220);
            c.fillStyle = 'rgba(0,255,136,0.4)';
            c.beginPath(); c.moveTo(60, 480); c.lineTo(260, 300); c.lineTo(460, 480); c.closePath(); c.fill();
            c.strokeStyle = '#00ff88'; c.lineWidth = 3; c.stroke();
            c.fillStyle = 'rgba(0,255,136,0.6)'; c.fillRect(540, 320, 180, 160);
            c.strokeStyle = '#00ff88'; c.strokeRect(540, 320, 180, 160);
            c.beginPath(); c.arc(880, 400, 90, 0, Math.PI * 2); c.stroke();
        }
        function drawSimple(c, W, H) {
            c.fillStyle = '#fff'; c.fillRect(0, 0, W, H);
            c.fillStyle = '#222'; c.font = 'bold 68px Helvetica, Arial, sans-serif';
            c.textAlign = 'center'; c.fillText('Example Domain', W / 2, 280);
            c.font = '24px Helvetica, Arial, sans-serif'; c.fillStyle = '#555';
            c.fillText('This domain is for use in illustrative examples', W / 2, 340);
            c.fillText('in documents. You may use this in literature', W / 2, 375);
            c.fillText('without prior coordination or asking for permission.', W / 2, 410);
            c.fillStyle = '#0066cc'; c.font = '22px Helvetica, Arial, sans-serif';
            c.fillText('More information...', W / 2, 470);
            c.textAlign = 'start';
        }
        function drawMdn(c, W, H) {
            c.fillStyle = '#1b1b1b'; c.fillRect(0, 0, W, H);
            c.fillStyle = '#000'; c.fillRect(0, 0, W, 100);
            c.fillStyle = '#fff'; c.font = 'bold 48px monospace'; c.fillText('MDN', 40, 68);
            c.fillStyle = '#aaa'; c.font = '22px monospace'; c.fillText('Web Docs', 145, 68);
            c.fillStyle = '#fff'; c.font = 'bold 56px sans-serif';
            c.fillText('Resources for developers,', 40, 200);
            c.fillText('by developers.', 40, 270);
            c.fillStyle = '#8cb4ff'; c.font = '26px sans-serif';
            c.fillText('HTML', 40, 360); c.fillText('CSS', 40, 400);
            c.fillText('JavaScript', 40, 440); c.fillText('Web APIs', 40, 480);
            c.fillStyle = '#ccc'; c.font = '20px sans-serif';
            c.fillText('Documenting the web platform since 2005.', 400, 360);
            c.fillText('Over 13,000 pages of reference material.', 400, 390);
        }

        function drawPageToStatic(idx) {
            const W = CANVAS_W, H = CANVAS_H;
            const style = PAGES[idx].style;
            if (style === 'wiki') drawWikipedia(sctx, W, H);
            else if (style === 'three') drawThree(sctx, W, H);
            else if (style === 'simple') drawSimple(sctx, W, H);
            else if (style === 'mdn') drawMdn(sctx, W, H);
            drawNavBar(sctx, idx, W, H);
            drawCalibBtn(sctx);
        }

        // ---------- Курсор и риплы ----------
        const ripples = [];
        let cursorU = null, cursorV = null;

        function drawCursor(c, u, v) {
            const x = u * CANVAS_W, y = v * CANVAS_H;
            c.strokeStyle = '#00ffff'; c.lineWidth = 3;
            c.beginPath(); c.arc(x, y, 14, 0, Math.PI * 2); c.stroke();
            c.fillStyle = 'rgba(0,255,255,0.35)'; c.fill();
        }
        function drawRipple(c, u, v, age) {
            const RIPPLE_MS = 700, t = age / RIPPLE_MS;
            if (t > 1) return false;
            const x = u * CANVAS_W, y = v * CANVAS_H;
            c.strokeStyle = `rgba(255,255,255,${1 - t})`;
            c.lineWidth = 5 * (1 - t) + 1;
            c.beginPath(); c.arc(x, y, 10 + t * 100, 0, Math.PI * 2); c.stroke();
            return true;
        }

        function updateCanvas() {
            ctx.clearRect(0, 0, CANVAS_W, CANVAS_H);
            ctx.drawImage(staticCanvas, 0, 0);
            const now = performance.now();
            for (let i = ripples.length - 1; i >= 0; i--)
                if (!drawRipple(ctx, ripples[i].u, ripples[i].v, now - ripples[i].start)) ripples.splice(i, 1);
            if (cursorU != null) drawCursor(ctx, cursorU, cursorV);
            views.forEach(v => v.screenTex.needsUpdate = true);
        }

        // ---------- Views ----------
        let views = [];
        let stereoEnabled = true;

        function destroyViews() {
            views.forEach(v => {
                if (v.renderer.domElement.parentNode) v.renderer.domElement.parentNode.removeChild(v.renderer.domElement);
                v.renderer.dispose(); v.screenTex.dispose();
            });
            views = [];
        }

        function createView(mode, width, height) {
            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(CAMERA_FOV, width / height, 1, 10000);
            camera.position.set(0, 0, 0);

            const renderer = new THREE.WebGLRenderer({ antialias: true });
            renderer.setSize(width, height);
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
            const el = renderer.domElement;
            el.style.position = 'fixed';
            el.style.top = '0';
            el.style.left = (mode === 'right') ? '50%' : '0';
            el.style.width = width + 'px';
            el.style.height = height + 'px';
            document.body.appendChild(el);

            const tex = new THREE.CanvasTexture(screenCanvas);
            tex.flipY = false;
            tex.minFilter = THREE.LinearFilter; tex.magFilter = THREE.LinearFilter;
            const mat = new THREE.MeshBasicMaterial({ map: tex, side: THREE.DoubleSide });
            const mesh = new THREE.Mesh(screenGeo, mat);
            mesh.position.set(screenOffsetX, screenOffsetY, -currentDist);
            scene.add(mesh);

            const edgesGeo = new THREE.EdgesGeometry(screenGeo);
            const frame = new THREE.LineSegments(edgesGeo, new THREE.LineBasicMaterial({ color: 0x1a3550 }));
            frame.position.copy(mesh.position);
            scene.add(frame);

            return { mode, scene, camera, renderer, screenMesh: mesh, screenTex: tex, frame };
        }

        function createStereoViews() {
            destroyViews();
            const w = window.innerWidth, h = window.innerHeight;
            views.push(createView('left', w / 2, h));
            views.push(createView('right', w / 2, h));
        }
        function createSingleView() {
            destroyViews();
            views.push(createView('single', window.innerWidth, window.innerHeight));
        }

        // ---------- UI ----------
        const ui = document.getElementById('ui');
        const btnPhone = document.getElementById('btnPhone');
        const btnPC = document.getElementById('btnPC');
        const pcPanel = document.getElementById('pcPanel');
        const peerIdInput = document.getElementById('peerIdInput');
        const btnConnect = document.getElementById('btnConnect');
        const btnCalibHTML = document.getElementById('btnCalibHTML');
        const btnStereo = document.getElementById('btnStereo');
        const idBadge = document.getElementById('idBadge');
        const statusEl = document.getElementById('status');
        const pageBar = document.getElementById('pageBar');
        const zoomBar = document.getElementById('zoomBar');

        function setStatus(t) { statusEl.textContent = t; console.log(t); }

        function applyPage(idx) {
            if (idx < 0 || idx >= PAGES.length) return;
            currentPage = idx;
            drawPageToStatic(idx);
            updatePageBarActive();
        }
        function applyPageAndSync(idx) {
            applyPage(idx);
            if (conn && conn.open) conn.send({ type: 'page', page: idx });
        }
        PAGES.forEach((p, i) => {
            const b = document.createElement('button');
            b.textContent = p.title;
            b.addEventListener('click', () => applyPageAndSync(i));
            pageBar.appendChild(b);
        });
        function updatePageBarActive() {
            Array.from(pageBar.children).forEach((btn, i) => btn.classList.toggle('active', i === currentPage));
        }

        function applyOffsetAndDist() {
            views.forEach(v => {
                v.screenMesh.position.set(screenOffsetX, screenOffsetY, -currentDist);
                v.frame.position.copy(v.screenMesh.position);
            });
        }

        zoomSlider.addEventListener('input', () => {
            const t = zoomSlider.value / 100;
            currentDist = MAX_DIST - t * (MAX_DIST - MIN_DIST);
            screenOffsetX = 0; screenOffsetY = 0;
            applyOffsetAndDist();
            if (conn && conn.open) conn.send({ type: 'dist', dist: currentDist, ox: 0, oy: 0 });
        });

        // ---------- Raycast ----------
        const raycaster = new THREE.Raycaster();
        const mouseNDC = new THREE.Vector2();

        function screenUVFromMouse(clientX, clientY, view) {
            const rect = view.renderer.domElement.getBoundingClientRect();
            mouseNDC.x = ((clientX - rect.left) / rect.width) * 2 - 1;
            mouseNDC.y = -((clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(mouseNDC, view.camera);
            const hits = raycaster.intersectObject(view.screenMesh);
            if (hits.length && hits[0].uv) return { u: hits[0].uv.x, v: hits[0].uv.y, point: hits[0].point.clone() };
            return null;
        }

        // ---------- State ----------
        let peer = null, conn = null;
        let isPhone = false, isPC = false;
        let phoneState = null;
        let pcConnected = false;
        const pcTargetQuat = new THREE.Quaternion();
        let lastCursorSent = 0;

        // ---------- Гироскоп (собственный) ----------
        let phoneAlphaRaw = 0, phoneBeta = 0, phoneGamma = 0;
        let lastAlphaVal = null, accumulatedAlpha = 0;
        let orientationReady = false;

        window.addEventListener('deviceorientation', (e) => {
            if (e.alpha === null || e.alpha === undefined) return;
            orientationReady = true;

            if (lastAlphaVal === null) lastAlphaVal = e.alpha;
            let d = e.alpha - lastAlphaVal;
            if (d > 180) d -= 360;
            if (d < -180) d += 360;
            accumulatedAlpha += d;
            lastAlphaVal = e.alpha;

            phoneAlphaRaw = accumulatedAlpha;
            phoneBeta = e.beta || 0;
            phoneGamma = e.gamma || 0;
        });

        function computePhoneQuat(out) {
            // Для горизонтального телефона в VR-очках: без Rx(-90)
            const a = THREE.MathUtils.degToRad(phoneAlphaRaw);
            const b = THREE.MathUtils.degToRad(phoneBeta);
            const g = THREE.MathUtils.degToRad(phoneGamma);
            const e = new THREE.Euler(b, a, -g, 'YXZ');
            out.setFromEuler(e);
        }

        // ---------- Калибровка ----------
        function triggerCalibration() {
            if (phoneState) {
                phoneState.needsCalibration = true;
                setStatus('Калибровка...');
            }
        }
        btnCalibHTML.addEventListener('click', triggerCalibration);

        // ---------- Стерео ----------
        btnStereo.addEventListener('click', () => {
            stereoEnabled = !stereoEnabled;
            if (stereoEnabled) { createStereoViews(); btnStereo.textContent = '👓 Стерео: ВКЛ'; }
            else              { createSingleView();  btnStereo.textContent = '👓 Стерео: ВЫКЛ'; }
        });

        const _v = new THREE.Vector3();
        function applyHeadToViews(q) {
            views.forEach(v => {
                v.camera.quaternion.copy(q);
                if (v.mode === 'left') {
                    _v.set(-IPD / 2, 0, 0).applyQuaternion(q); v.camera.position.copy(_v);
                } else if (v.mode === 'right') {
                    _v.set(IPD / 2, 0, 0).applyQuaternion(q); v.camera.position.copy(_v);
                } else v.camera.position.set(0, 0, 0);
            });
        }

        const _euler = new THREE.Euler();
        function stabilizeHorizon(q) {
            _euler.setFromQuaternion(q, 'YXZ');
            _euler.z = 0;
            _euler.x = Math.max(-MAX_PITCH, Math.min(MAX_PITCH, _euler.x));
            q.setFromEuler(_euler);
        }

        // ---------- Телефон ----------
        btnPhone.addEventListener('click', async () => {
            isPhone = true;
            ui.style.display = 'none';
            btnCalibHTML.style.display = 'block';
            btnStereo.style.display = 'block';
            pageBar.style.display = 'flex';
            zoomBar.style.display = 'flex';

            try {
                if (typeof DeviceOrientationEvent !== 'undefined' &&
                    typeof DeviceOrientationEvent.requestPermission === 'function') {
                    const r = await DeviceOrientationEvent.requestPermission();
                    if (r !== 'granted') { alert('Гироскоп запрещён'); return; }
                }
            } catch (e) { alert('Ошибка: ' + e.message); return; }

            createStereoViews();

            const shortId = 'vr-' + Math.random().toString(36).slice(2, 8);
            peer = new Peer(shortId, { host: PEER_HOST, port: PEER_PORT, path: PEER_PATH, key: PEER_KEY, secure: PEER_SECURE });

            peer.on('open', (id) => {
                setStatus('Ваш ID: ' + id);
                idBadge.textContent = 'ID: ' + id;
                idBadge.style.display = 'block';
            });

            peer.on('connection', (c) => {
                conn = c;
                setStatus('Компьютер подключён');
                conn.on('open', () => {
                    conn.send({ type: 'page', page: currentPage });
                    conn.send({ type: 'dist', dist: currentDist, ox: screenOffsetX, oy: screenOffsetY });
                });
                conn.on('data', (data) => {
                    if (data.type === 'cursor') {
                        cursorU = (data.u >= 0) ? data.u : null;
                        cursorV = (data.v >= 0) ? data.v : null;
                    } else if (data.type === 'click') {
                        ripples.push({ u: data.u, v: data.v, start: performance.now() });
                    } else if (data.type === 'calibrate') {
                        triggerCalibration();
                    } else if (data.type === 'page') {
                        applyPage(data.page);
                    } else if (data.type === 'dist') {
                        currentDist = data.dist;
                        screenOffsetX = data.ox || 0;
                        screenOffsetY = data.oy || 0;
                        applyOffsetAndDist();
                        zoomSlider.value = ((MAX_DIST - data.dist) / (MAX_DIST - MIN_DIST)) * 100;
                    }
                });
                conn.on('error', (err) => setStatus('Ошибка: ' + err));
            });

            peer.on('error', (err) => setStatus('Peer error: ' + err.type));

            phoneState = {
                offsetQuat: new THREE.Quaternion(),
                smoothedQuat: new THREE.Quaternion(),
                needsCalibration: true,
                calibrated: false
            };
        });

        // ---------- Компьютер ----------
        btnPC.addEventListener('click', () => {
            isPC = true;
            btnPhone.style.display = 'none'; btnPC.style.display = 'none';
            pcPanel.style.display = 'flex';
        });

        btnConnect.addEventListener('click', () => {
            const remoteId = peerIdInput.value.trim();
            if (!remoteId) return alert('Введите ID');
            ui.style.display = 'none';
            pageBar.style.display = 'flex';

            createSingleView();

            peer = new Peer({ host: PEER_HOST, port: PEER_PORT, path: PEER_PATH, key: PEER_KEY, secure: PEER_SECURE });

            peer.on('open', () => {
                setStatus('Подключение к ' + remoteId + '...');
                conn = peer.connect(remoteId);
                conn.on('open', () => {
                    pcConnected = true;
                    pcTargetQuat.copy(views[0].camera.quaternion);
                    setStatus('Соединение установлено');
                });
                conn.on('data', (data) => {
                    if (data.q) pcTargetQuat.set(data.q[0], data.q[1], data.q[2], data.q[3]);
                    else if (data.type === 'page') applyPage(data.page);
                    else if (data.type === 'dist') {
                        currentDist = data.dist;
                        screenOffsetX = data.ox || 0;
                        screenOffsetY = data.oy || 0;
                        applyOffsetAndDist();
                    }
                });
                conn.on('error', (err) => setStatus('Ошибка: ' + err));
                conn.on('close', () => { pcConnected = false; setStatus('Соединение закрыто'); });
            });
            peer.on('error', (err) => setStatus('Peer error: ' + err.type));

            window.addEventListener('mousemove', (e) => {
                if (!isPC || !views[0]) return;
                const now = performance.now();
                if (now - lastCursorSent < 33) return;
                lastCursorSent = now;
                const uv = screenUVFromMouse(e.clientX, e.clientY, views[0]);
                if (uv) {
                    cursorU = uv.u; cursorV = uv.v;
                    if (conn && conn.open) conn.send({ type: 'cursor', u: uv.u, v: uv.v });
                } else {
                    cursorU = null; cursorV = null;
                    if (conn && conn.open) conn.send({ type: 'cursor', u: -1, v: -1 });
                }
            });

            window.addEventListener('click', (e) => {
                if (!isPC || !views[0]) return;
                if (e.target !== views[0].renderer.domElement) return;
                const uv = screenUVFromMouse(e.clientX, e.clientY, views[0]);
                if (!uv) return;

                // Кнопка калибровки
                if (uv.u >= CALIB_UV.x && uv.u <= CALIB_UV.x + CALIB_UV.w &&
                    uv.v >= CALIB_UV.y && uv.v <= CALIB_UV.y + CALIB_UV.h) {
                    ripples.push({ u: uv.u, v: uv.v, start: performance.now() });
                    if (conn && conn.open) conn.send({ type: 'calibrate' });
                    setStatus('→ Калибровка отправлена');
                    return;
                }

                // Нижняя панель навигации
                if (uv.v > 0.9) {
                    const idx = Math.floor(uv.u * PAGES.length);
                    if (idx >= 0 && idx < PAGES.length) applyPageAndSync(idx);
                }

                ripples.push({ u: uv.u, v: uv.v, start: performance.now() });
                if (conn && conn.open) conn.send({ type: 'click', u: uv.u, v: uv.v });
            });

            // Зум колесом с приближением к курсору
            window.addEventListener('wheel', (e) => {
                if (!isPC || !views[0]) return;
                e.preventDefault();
                const mouseClientX = e.clientX, mouseClientY = e.clientY;
                const uv = screenUVFromMouse(mouseClientX, mouseClientY, views[0]);
                const oldD = currentDist;
                let newD = oldD * Math.exp(e.deltaY * 0.001);
                newD = Math.max(MIN_DIST, Math.min(MAX_DIST, newD));
                if (newD === oldD) return;
                if (uv && uv.point) {
                    const p = uv.point;
                    const deltaZ = oldD - newD;
                    if (Math.abs(p.z) > 1) {
                        const dx = p.x * deltaZ / p.z;
                        const dy = p.y * deltaZ / p.z;
                        screenOffsetX += dx; screenOffsetY += dy;
                    }
                }
                currentDist = newD;
                applyOffsetAndDist();
                zoomSlider.value = ((MAX_DIST - newD) / (MAX_DIST - MIN_DIST)) * 100;
                if (conn && conn.open) conn.send({ type: 'dist', dist: newD, ox: screenOffsetX, oy: screenOffsetY });
            }, { passive: false });
        });

        // ---------- Ресайз ----------
        window.addEventListener('resize', () => {
            const w = window.innerWidth, h = window.innerHeight;
            views.forEach(v => {
                const vw = (v.mode === 'single') ? w : w / 2;
                v.renderer.setSize(vw, h);
                v.renderer.domElement.style.width = vw + 'px';
                v.camera.aspect = vw / h;
                v.camera.updateProjectionMatrix();
            });
        });

        // ---------- Init ----------
        drawPageToStatic(currentPage);
        updatePageBarActive();

        // ---------- Анимация ----------
        let lastSent = 0, lastFrameTime = performance.now();
        const _q = new THREE.Quaternion();

        function animate() {
            requestAnimationFrame(animate);
            const now = performance.now();
            const delta = Math.min((now - lastFrameTime) / 1000, 0.1);
            lastFrameTime = now;

            if (isPhone && phoneState) {
                const { offsetQuat, smoothedQuat } = phoneState;

                if (phoneState.needsCalibration && orientationReady) {
                    computePhoneQuat(_q);
                    offsetQuat.copy(_q).invert();
                    phoneState.needsCalibration = false;
                    phoneState.calibrated = true;
                    computePhoneQuat(_q).multiply(offsetQuat);
                    stabilizeHorizon(_q);
                    smoothedQuat.copy(_q);
                    setStatus('Откалибровано ✅');
                } else if (phoneState.calibrated) {
                    computePhoneQuat(_q).multiply(offsetQuat);
                    stabilizeHorizon(_q);
                    const alpha = 1 - Math.exp(-PHONE_SMOOTHING * delta);
                    smoothedQuat.slerp(_q, alpha);
                }

                if (phoneState.calibrated) applyHeadToViews(smoothedQuat);

                if (now - lastSent > 33 && conn && conn.open) {
                    const q = smoothedQuat;
                    conn.send({ q: [q.x, q.y, q.z, q.w] });
                    lastSent = now;
                }
            }

            if (isPC && pcConnected && views[0]) {
                const alpha = 1 - Math.exp(-PC_SMOOTHING * delta);
                views[0].camera.quaternion.slerp(pcTargetQuat, alpha);
            }

            updateCanvas();
            views.forEach(v => v.renderer.render(v.scene, v.camera));
        }

        animate();
    </script>
</body>
</html>