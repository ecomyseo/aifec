/*!
 * AIFEC — el dictado por voz de «rellénalo de una vez» (tema base). Sin dependencias.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * Solo se carga en la caja y con el dictado encendido. El navegador escribe lo que oye (SpeechRecognition); donde no sabe
 * (Firefox) o su servicio falla, o siempre si la tienda pone la IA primero, se graba y lo escribe la IA de la tienda (WAV
 * mono de 16 kHz); si entonces falla la IA, queda el navegador. Los campos los rellena checkout.js; los textos, la página.
 * Mientras escucha se ve (aviso, volumen y tiempo) y «Limpiar» borra el texto y devuelve los campos a como estaban.
 */
(function () {
  'use strict';

  function dictation(box) {
    var button = box.querySelector('[data-af-voice-run]');
    var label = box.querySelector('[data-af-voice-label]');
    var area = box.querySelector('[data-af-understand-text]');
    var status = box.querySelector('[data-af-understand-status]');
    var meter = box.querySelector('[data-af-voice-meter]');
    var level = box.querySelector('[data-af-voice-level]');
    var clock = box.querySelector('[data-af-voice-time]');
    var clear = box.querySelector('[data-af-voice-clear]');
    var url = box.getAttribute('data-af-voice-url');
    var max = (parseInt(box.getAttribute('data-af-voice-max'), 10) || 60) * 1000;
    var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    var AudioCtx = window.AudioContext || window.webkitAudioContext;
    var mode = box.getAttribute('data-af-voice');
    var first = mode === 'first';
    var canRecord = (first || mode === 'ai') && !!(navigator.mediaDevices
      && navigator.mediaDevices.getUserMedia && window.MediaRecorder && AudioCtx && window.btoa);
    if (!button || !label || !area || (!Recognition && !canRecord)) {
      return;
    }
    var engine = Recognition && !(first && canRecord) ? 'browser' : 'ai';
    var current = null; // lo que está escuchando ahora: { stop, cancel }
    var writing = false;
    var before = null; // los campos de la caja justo antes de rellenar
    var changed = []; // los que se han rellenado, con lo que tenían
    var spoken = false;

    // Para saber cuántos lo usan (módulo «Medición»); nunca lleva lo dicho ni lo escrito.
    function track(data) {
      if (window.AifecDataEvent) {
        window.AifecDataEvent(data);
      }
    }

    function listening(on) {
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
      button.classList.toggle('is-listening', on);
      label.textContent = label.getAttribute(on ? 'data-af-voice-stop' : 'data-af-voice-start');
    }

    // El aviso; mientras se prepara, se escucha o se escribe, además se pinta como estado.
    function say(key) {
      if (/^(wait|listening|quiet|writing)$/.test(key)) {
        box.setAttribute('data-af-voice-state', key);
      } else {
        box.removeAttribute('data-af-voice-state');
      }
      if (meter) {
        meter.hidden = !(engine === 'ai' && (key === 'listening' || key === 'quiet'));
      }
      if (status) {
        status.textContent = key ? box.getAttribute('data-af-voice-' + key) || '' : '';
      }
      tidy();
    }

    // Al cancelar se quita el aviso de escucha; si «Limpiar» ya ha puesto el suyo, se queda.
    function idle() {
      if (box.getAttribute('data-af-voice-state')) {
        say('');
      }
    }

    // El volumen que entra por el micrófono y el tiempo que lleva escuchando.
    function measure(volume, elapsed) {
      var seconds = Math.floor(elapsed / 1000);
      if (level) {
        level.style.width = Math.min(100, Math.round(volume * 800)) + '%';
      }
      if (clock) {
        clock.textContent = Math.floor(seconds / 60) + ':' + ('0' + (seconds % 60)).slice(-2);
      }
    }

    function tidy() {
      if (clear) {
        clear.hidden = writing || !(area.value || changed.length);
      }
    }

    function remember() {
      before = Array.prototype.slice.call(area.form ? area.form.elements : []).map(function (field) {
        return { field: field, was: field.value };
      });
    }

    // checkout.js avisa de que ha rellenado: se apunta lo que ha cambiado.
    function note() {
      if (!before || status.textContent !== box.getAttribute('data-af-done')) {
        return;
      }
      track({ event: 'quick_fill', method: spoken ? 'voice' : 'text' });
      before.forEach(function (item) {
        if (item.field.type !== 'hidden' && item.field.value !== item.was) {
          item.set = item.field.value;
          changed.push(item);
        }
      });
      before = null;
      tidy();
    }

    // «Limpiar»: fuera el texto y lo rellenado, salvo lo que el cliente haya corregido después a mano.
    function wipe() {
      if (current) {
        current.cancel();
      }
      area.value = '';
      spoken = false;
      changed.reverse().forEach(function (item) {
        if (item.field.value === item.set) {
          item.field.value = item.was;
          item.field.dispatchEvent(new Event('input', { bubbles: true }));
          item.field.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
      changed = [];
      before = null;
      say('cleared');
      area.focus();
    }

    function join(before, heard) {
      return ((before ? before + ' ' : '') + heard).slice(0, area.maxLength > 0 ? area.maxLength : 2000);
    }

    // La lengua de la página, con la variante del navegador si es la misma («es-MX» en una tienda en español).
    function language() {
      var page = box.getAttribute('data-af-voice-lang') || 'es';
      var own = navigator.language || '';
      var short = page.toLowerCase().split('-')[0];
      if (own.indexOf('-') > 0 && own.toLowerCase().split('-')[0] === short) {
        return own;
      }
      return { es: 'es-ES', en: 'en-GB', ca: 'ca-ES', eu: 'eu-ES', gl: 'gl-ES', fr: 'fr-FR', de: 'de-DE', it: 'it-IT', pt: 'pt-PT' }[page] || page;
    }

    function listen() {
      var recognition = new Recognition();
      var earlier = area.value.trim();
      var heard = '';
      var failure = '';
      var cancelled = false;
      var quiet = 0;
      var limit = 0;

      function stop() {
        recognition.stop();
      }

      function rest(ms) {
        window.clearTimeout(quiet);
        quiet = window.setTimeout(stop, ms);
      }

      recognition.lang = language();
      recognition.interimResults = true;
      // En Android la escucha seguida repite las palabras: allí se para en la primera pausa.
      recognition.continuous = !/android/i.test(navigator.userAgent);
      recognition.onresult = function (event) {
        var text = '';
        for (var i = 0; i < event.results.length; i += 1) {
          text += event.results[i][0].transcript + ' ';
        }
        heard = text.replace(/\s+/g, ' ').trim();
        area.value = join(earlier, heard);
        if (box.getAttribute('data-af-voice-state') !== 'listening') {
          say('listening');
        }
        tidy();
        rest(4000);
      };
      recognition.onaudiostart = function () {
        say('listening');
      };
      recognition.onerror = function (event) {
        failure = event.error || 'failed';
      };
      recognition.onend = function () {
        window.clearTimeout(quiet);
        window.clearTimeout(limit);
        current = null;
        listening(false);
        if (cancelled) {
          idle();
        } else if (heard) {
          spoken = true;
          say('');
          fill();
        } else if (canRecord && /^(network|service-not-allowed|language-not-supported)$/.test(failure)) {
          engine = 'ai';
          record();
        } else if (/^(not-allowed|service-not-allowed|audio-capture)$/.test(failure)) {
          say('denied');
        } else {
          say(failure && failure !== 'no-speech' && failure !== 'aborted' ? 'failed' : 'nothing');
        }
      };

      try {
        recognition.start();
      } catch (error) {
        if (canRecord) {
          engine = 'ai';
          record();
        } else {
          say('failed');
        }
        return;
      }
      current = {
        stop: stop,
        cancel: function () {
          cancelled = true;
          recognition.abort();
        }
      };
      listening(true);
      say('wait');
      rest(10000);
      limit = window.setTimeout(stop, max);
    }

    // Un WAV mono de 16 kHz y 16 bits en base64, o '' si en la grabación no suena nada.
    function wav(audio) {
      var rate = 16000;
      var ratio = audio.sampleRate / rate;
      var length = Math.min(Math.floor(audio.length / ratio), Math.floor(max / 1000) * rate);
      var channels = [];
      var c;
      for (c = 0; c < audio.numberOfChannels; c += 1) {
        channels.push(audio.getChannelData(c));
      }
      var view = new DataView(new ArrayBuffer(44 + length * 2));
      var peak = 0;
      function ascii(offset, text) {
        for (var i = 0; i < text.length; i += 1) {
          view.setUint8(offset + i, text.charCodeAt(i));
        }
      }
      ascii(0, 'RIFF');
      view.setUint32(4, 36 + length * 2, true);
      ascii(8, 'WAVEfmt ');
      view.setUint32(16, 16, true);
      view.setUint16(20, 1, true);
      view.setUint16(22, 1, true);
      view.setUint32(24, rate, true);
      view.setUint32(28, rate * 2, true);
      view.setUint16(32, 2, true);
      view.setUint16(34, 16, true);
      ascii(36, 'data');
      view.setUint32(40, length * 2, true);
      for (var i = 0; i < length; i += 1) {
        var from = Math.floor(i * ratio);
        var to = Math.min(audio.length, Math.max(from + 1, Math.floor((i + 1) * ratio)));
        var sum = 0;
        for (var j = from; j < to; j += 1) {
          for (c = 0; c < channels.length; c += 1) {
            sum += channels[c][j];
          }
        }
        var sample = Math.max(-1, Math.min(1, sum / ((to - from) * channels.length)));
        peak = Math.max(peak, Math.abs(sample));
        view.setInt16(44 + i * 2, Math.round(sample * 32767), true);
      }
      if (length < rate * 0.3 || peak < 0.02) {
        return '';
      }
      var bytes = new Uint8Array(view.buffer);
      var binary = '';
      for (var k = 0; k < bytes.length; k += 32768) {
        binary += String.fromCharCode.apply(null, bytes.subarray(k, k + 32768));
      }
      return window.btoa(binary);
    }

    // Con la IA primero, si falla, la siguiente pulsación dicta con el navegador.
    function fallback() {
      if (first && Recognition) {
        engine = 'browser';
      }
    }

    function write(context, blob) {
      writing = true;
      button.disabled = true;
      say('writing');
      new Response(blob).arrayBuffer().then(function (buffer) {
        return new Promise(function (resolve, reject) {
          var decoding = context.decodeAudioData(buffer, resolve, reject);
          if (decoding && decoding.catch) {
            decoding.catch(reject);
          }
        });
      }).then(function (audio) {
        var data = wav(audio);
        if (!data) {
          return { ok: true, text: '' };
        }
        var body = new FormData();
        body.append('audio', data);
        return send(body);
      }).then(function (data) {
        if (data && data.redirect) {
          window.location.href = data.redirect;
        } else if (data && data.ok && data.text) {
          area.value = join(area.value.trim(), data.text);
          spoken = true;
          say('');
          writing = false;
          fill();
        } else if (data && data.ok) {
          say('nothing');
        } else if (data && data.error && status) {
          fallback();
          say('');
          status.textContent = data.error;
        } else {
          fallback();
          say('failed');
        }
      }).catch(function () {
        fallback();
        say('failed');
      }).then(function () {
        writing = false;
        button.disabled = false;
        tidy();
        if (context.close) {
          context.close();
        }
      });
    }

    function record() {
      var cancelled = false;
      var finish = function () {
        cancelled = true;
        current = null;
        listening(false);
        say('');
      };
      // El contexto de audio se crea con la pulsación todavía reciente (Safari no lo arranca después).
      var context = new AudioCtx();
      current = { stop: finish, cancel: finish };
      listening(true);
      say('wait');
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
        function release() {
          stream.getTracks().forEach(function (track) {
            track.stop();
          });
        }
        if (cancelled) {
          release();
          context.close();
          return;
        }
        var recorder = new window.MediaRecorder(stream);
        var chunks = [];
        var analyser = context.createAnalyser();
        analyser.fftSize = 2048;
        context.createMediaStreamSource(stream).connect(analyser);
        if (context.resume) {
          context.resume();
        }
        var samples = new Uint8Array(analyser.fftSize);
        var started = Date.now();
        var heardAt = 0;
        var watch = 0;

        function stop() {
          if (recorder.state !== 'inactive') {
            recorder.stop();
          }
        }

        recorder.ondataavailable = function (event) {
          if (event.data && event.data.size) {
            chunks.push(event.data);
          }
        };
        recorder.onstop = function () {
          window.clearInterval(watch);
          release();
          current = null;
          listening(false);
          if (cancelled) {
            idle();
            context.close();
          } else {
            write(context, new Blob(chunks, { type: recorder.mimeType }));
          }
        };
        recorder.start();
        current = {
          stop: stop,
          cancel: function () {
            cancelled = true;
            stop();
          }
        };
        measure(0, 0);
        say('listening');
        // Se para solo: tres segundos callado después de hablar, diez sin decir nada o al llegar al máximo.
        watch = window.setInterval(function () {
          analyser.getByteTimeDomainData(samples);
          var sum = 0;
          for (var i = 0; i < samples.length; i += 1) {
            var level = (samples[i] - 128) / 128;
            sum += level * level;
          }
          var now = Date.now();
          var volume = Math.sqrt(sum / samples.length);
          if (volume > 0.015) {
            heardAt = now;
          }
          measure(volume, now - started);
          var state = !heardAt && now - started > 4000 ? 'quiet' : 'listening';
          if (box.getAttribute('data-af-voice-state') !== state) {
            say(state);
          }
          if (now - started >= max || (heardAt ? now - heardAt > 3000 : now - started > 10000)) {
            stop();
          }
        }, 150);
      }).catch(function (error) {
        if (context.close) {
          context.close();
        }
        if (cancelled) {
          return;
        }
        current = null;
        listening(false);
        say(error && /NotAllowed|Security|NotFound|NotReadable/.test(error.name) ? 'denied' : 'failed');
      });
    }

    button.hidden = false;
    if (status && window.MutationObserver) {
      new MutationObserver(note).observe(status, { childList: true });
    }
    area.addEventListener('input', tidy);
    reveal('[data-af-voice-note="browser"]', !!Recognition);
    reveal('[data-af-voice-note="ai"]', canRecord);
    reveal('[data-af-voice-note="first"]', true);
    window.addEventListener('pagehide', function () {
      if (current) {
        current.cancel();
      }
    });

    function toggle() {
      if (writing) {
        return;
      }
      if (current) {
        current.stop();
        return;
      }
      track({ event: 'dictation_start', method: engine });
      if (engine === 'browser') {
        listen();
      } else {
        record();
      }
    }

    // Se atiende en la bajada del clic, antes que checkout.js: si se está escuchando, «Rellenar» para la escucha (y al
    // acabar se rellena solo), y mientras se escribe lo oído no hace nada.
    box.addEventListener('click', function (event) {
      if (pressed(event.target, 'data-af-voice-run')) {
        event.preventDefault();
        event.stopPropagation();
        toggle();
      } else if (pressed(event.target, 'data-af-understand-run')) {
        if (current || writing) {
          event.preventDefault();
          event.stopPropagation();
          if (current) {
            current.stop();
          }
        } else {
          remember();
        }
      } else if (pressed(event.target, 'data-af-voice-clear') && !writing) {
        event.preventDefault();
        wipe();
      }
    }, true);

    // Rellenar los campos es cosa de checkout.js: se pulsa su botón.
    function fill() {
      var run = box.querySelector('[data-af-understand-run]');
      if (run) {
        run.click();
      }
    }

    function reveal(selector, visible) {
      Array.prototype.slice.call(box.querySelectorAll(selector)).forEach(function (node) {
        node.hidden = !visible;
      });
    }

    function pressed(node, attribute) {
      while (node && node !== box) {
        if (node.nodeType === 1 && node.hasAttribute(attribute)) {
          return true;
        }
        node = node.parentNode;
      }
      return false;
    }

    function send(body) {
      return fetch(url, {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' }
      }).then(function (response) {
        return response.json().catch(function () {
          return null;
        });
      });
    }
  }

  var box = document.querySelector('[data-af-checkout] [data-af-understand][data-af-voice]');
  if (box && window.fetch && typeof FormData !== 'undefined') {
    dictation(box);
  }
})();
