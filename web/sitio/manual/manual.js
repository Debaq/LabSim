// Manuales de LabSim: índice que sigue la lectura, buscador, menú en celular y lupa.
(() => {
  const indice = document.getElementById("indice");
  const enlaces = [...indice.querySelectorAll("a[href^='#']")];
  const porId = new Map(enlaces.map(a => [a.getAttribute("href").slice(1), a]));

  // Marca en el índice la sección que se está leyendo.
  const titulos = [...document.querySelectorAll(".contenido h1[id], .contenido h2[id]")];
  const vigia = new IntersectionObserver(entradas => {
    for (const e of entradas) {
      if (!e.isIntersecting) continue;
      enlaces.forEach(a => a.classList.remove("actual"));
      const a = porId.get(e.target.id);
      if (a) a.classList.add("actual");
    }
  }, {rootMargin: "-70px 0px -75% 0px"});
  titulos.forEach(t => vigia.observe(t));

  // Buscador: deja en el índice solo las secciones que contienen el texto.
  const quitarTildes = s => s.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();
  const secciones = [...document.querySelectorAll(".contenido .sec")].map(s => {
    const h = s.querySelector("h2[id]");
    return {id: h && h.id, texto: quitarTildes(s.textContent)};
  });
  const buscar = document.getElementById("buscar"), sinResultados = document.getElementById("sin-resultados");
  buscar.addEventListener("input", () => {
    const q = quitarTildes(buscar.value.trim());
    let visibles = 0;
    for (const s of secciones) {
      const li = porId.get(s.id)?.parentElement;
      if (!li) continue;
      const ok = !q || s.texto.includes(q);
      li.hidden = !ok;
      if (ok) visibles++;
    }
    indice.querySelectorAll("li.parte").forEach(p => {
      p.hidden = q && !p.querySelector("ul li:not([hidden])");
    });
    sinResultados.hidden = visibles > 0;
  });

  // Celular: el índice se abre como panel y se cierra al elegir.
  const boton = document.querySelector(".menu-movil");
  boton.addEventListener("click", () => {
    const abierto = indice.classList.toggle("abierto");
    boton.setAttribute("aria-expanded", abierto);
  });
  indice.addEventListener("click", e => {
    if (e.target.closest("a[href^='#']")) { indice.classList.remove("abierto"); boton.setAttribute("aria-expanded", false); }
  });

  // Lupa: clic en una captura la abre grande.
  const lupa = document.getElementById("lupa");
  document.querySelector(".contenido").addEventListener("click", e => {
    const img = e.target.closest("img");
    if (!img || !lupa.showModal) return;
    lupa.querySelector("img").src = img.currentSrc || img.src;
    lupa.querySelector("p").textContent = img.alt || "";
    lupa.showModal();
  });
  lupa.addEventListener("click", e => { if (e.target === lupa || e.target.tagName === "BUTTON") lupa.close(); });
})();
