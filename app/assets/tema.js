/* Fluxus — tema dell'interfaccia (dalla 1.1.0).
 *
 * Tre temi, ognuno chiaro o scuro: Classico (la grafica di sempre), Glass
 * (vetro, luci, trasparenze) e Flat (le forme del Glass, senza vetro). La
 * scelta è di questo browser: sta in localStorage, con una chiave per ogni
 * installazione (data-tema-istanza su <html>), così il collaudo e la
 * produzione sulla stessa macchina non si scambiano il tema.
 *
 * Si carica nel <head>, DOPO i fogli di stile e PRIMA del <body>: scrive
 * data-tema e data-luce su <html> prima che la pagina si disegni, così non si
 * vede un lampo del tema sbagliato.
 *
 * Classico chiaro è il predefinito e non porta la classe fm-temato: temi.css
 * ridipinge solo sotto quella classe, quindi la grafica di sempre resta
 * esattamente com'era.
 *
 *   <button data-tema-scelta="classico|glass|flat">   scelta del tema
 *   <button data-luce-scelta="chiaro|scuro">          scelta della luce
 *   [data-tema-nome]                                  dove si scrive il nome
 */
(function () {
    'use strict';

    var TEMI = ['classico', 'glass', 'flat'];
    var LUCI = ['chiaro', 'scuro'];
    var NOMI = { classico: 'Classico', glass: 'Glass', flat: 'Flat' };
    var radice = document.documentElement;
    var chiave = 'fluxus-tema:' + (radice.getAttribute('data-tema-istanza') || '');

    function leggi() {
        var v = {};
        try {
            v = JSON.parse(window.localStorage.getItem(chiave) || '{}') || {};
        } catch (e) {
            v = {};
        }
        return {
            tema: TEMI.indexOf(v.tema) >= 0 ? v.tema : 'classico',
            luce: LUCI.indexOf(v.luce) >= 0 ? v.luce : 'chiaro'
        };
    }

    var stato = leggi();

    function nome() {
        return NOMI[stato.tema] + ' ' + stato.luce;
    }

    // Segna le scelte nella tendina e scrive il nome del tema dove serve.
    // Alla prima chiamata la tendina non esiste ancora: si rifà al caricamento.
    function segna() {
        var b = document.querySelectorAll('[data-tema-scelta],[data-luce-scelta]');
        for (var i = 0; i < b.length; i++) {
            var on = b[i].hasAttribute('data-tema-scelta')
                ? b[i].getAttribute('data-tema-scelta') === stato.tema
                : b[i].getAttribute('data-luce-scelta') === stato.luce;
            b[i].setAttribute('aria-pressed', String(on));
        }
        var n = document.querySelectorAll('[data-tema-nome]');
        for (var j = 0; j < n.length; j++) {
            n[j].setAttribute('aria-label', 'Tema: ' + nome());
            if (n[j].hasAttribute('uk-tooltip')) {
                n[j].setAttribute('uk-tooltip', 'title: Tema: ' + nome() + '; pos: bottom');
            }
        }
    }

    function applica() {
        radice.setAttribute('data-tema', stato.tema);
        radice.setAttribute('data-luce', stato.luce);
        var predefinito = stato.tema === 'classico' && stato.luce === 'chiaro';
        if (predefinito) radice.classList.remove('fm-temato');
        else radice.classList.add('fm-temato');
        segna();
    }

    applica();
    document.addEventListener('DOMContentLoaded', segna);

    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-tema-scelta],[data-luce-scelta]');
        if (!b) return;
        var tema = b.getAttribute('data-tema-scelta');
        var luce = b.getAttribute('data-luce-scelta');
        if (tema && TEMI.indexOf(tema) >= 0) stato.tema = tema;
        if (luce && LUCI.indexOf(luce) >= 0) stato.luce = luce;
        applica();
        try {
            window.localStorage.setItem(chiave, JSON.stringify(stato));
        } catch (e) {
            // Finestra privata o spazio esaurito: il tema vale finché la pagina
            // resta aperta, ed è tutto ciò che si può fare.
        }
    });

    // Un'altra scheda dello stesso browser ha cambiato tema: ci si allinea.
    window.addEventListener('storage', function (ev) {
        if (ev.key !== chiave) return;
        stato = leggi();
        applica();
    });
})();
