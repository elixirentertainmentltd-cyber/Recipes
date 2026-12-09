/* The recipe is rendered locally; no third-party request or print dialog. */
(function (root) {
  'use strict';
  const base = '/assets/recipe-pdf/';
  const palette = { ink: '#2B2830', accent: '#9B3347', stripe: '#CA495A', paper: '#FEFAF4', panel: '#F7E7DD' };

  function fileName(title) {
    const name = title.normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
      .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 100).replace(/-$/, '');
    return (name || 'elixir-recipe') + '.pdf';
  }

  function renderRecipe(recipe, Pdf, assets) {
    const pdf = new Pdf({format: 'a4', unit: 'mm', compress: true, putOnlyUsedFonts: true});
    pdf.setProperties({title: recipe.title, author: 'You Batter Believe It', subject: 'Recipe'});
    for (const style of ['normal', 'bold']) {
      const name = style + '.ttf';
      pdf.addFileToVFS(name, assets[style]);
      pdf.addFont(name, 'DejaVu', style);
    }
    const left = 14, wide = 182, right = 88, col = 63, methodWidth = 100, bottom = 278;
    const draw = (text, x, y, size = 10, weight = 'normal', tint = palette.ink) => {
      pdf.setFont('DejaVu', weight).setFontSize(size).setTextColor(tint);
      pdf.text(text, x, y);
    };
    const lines = (text, width, size = 10, weight = 'normal') => {
      pdf.setFont('DejaVu', weight).setFontSize(size);
      return pdf.splitTextToSize(String(text).trim(), width);
    };
    let pageNumber = 0;
    function newPage() {
      if (pageNumber++) pdf.addPage();
      pdf.setFillColor(palette.paper).rect(0, 0, 210, 297, 'F');
      pdf.setFillColor(palette.stripe).rect(0, 0, 210, 3, 'F');
      pdf.addImage(assets.logo, 'PNG', left, 10, 35, 17.5, 'elixir-logo');
      draw('YOU BATTER BELIEVE IT', left, 289, 7.5, 'bold', palette.accent);
      pdf.setFont('DejaVu','normal').setFontSize(7.5).setTextColor(palette.accent);
      pdf.textWithLink('View the online recipe', 69, 289, {url: recipe.url});
      draw('PAGE ' + pageNumber, 178, 289, 7.5, 'bold', palette.accent);
    }
    const ensure = (y, need) => { if (y + need > bottom) { newPage(); return 37; } return y; };
    newPage();
    const heading = lines(recipe.title, wide, 24, 'bold');
    let y = 38;
    for (const line of heading) { y = ensure(y, 10); draw(line, left, y, 24, 'bold'); y += 10; }
    if (recipe.summary) {
      for (const line of lines(recipe.summary, wide, 10.8)) {
        y = ensure(y, 5); draw(line, left, y, 10.8); y += 5;
      }
    }
    y = ensure(y + 5, 43);
    pdf.setFillColor(palette.panel).rect(left, y - 4, wide, 13, 'F');
    const labels = [`SERVES ${recipe.serves || '–'}`, `PREP ${recipe.prep} MIN`, `COOK ${recipe.cook} MIN`, `TOTAL ${recipe.total} MIN`];
    labels.forEach((s, i) => {
      const xl = left + 4 + i * 45;
      const ls = lines(s, 42, 8, 'bold');
      draw(ls.slice(0, 2), xl, y + (ls.length > 1 ? 1 : 4), 8, 'bold', palette.accent);
    });
    y += 21;
    function columnItems(items, width, numbered) {
      return items.flatMap((entry, i) => {
        const item = numbered ? {text: entry} : entry;
        const weight = item.heading ? 'bold' : 'normal';
        return lines(item.text, width, 9.4, weight).map((t, j, list) => ({
          t, weight, number: numbered && j === 0 ? String(i + 1).padStart(2, '0') : '',
          gap: 4.35 + (j === list.length - 1 ? 1.65 : 0),
          keep: item.heading && j === list.length - 1 ? 5 : 0,
        }));
      });
    }
    const content = [
      {title:'INGREDIENTS', x:left, textX:left, items:columnItems(recipe.ingredients, col, false), idx:0},
      {title:'METHOD', x:right, textX:right + 9, items:columnItems(recipe.method, methodWidth, true), idx:0},
    ];
    let remaining = true;
    while (remaining) {
      let end = y;
      for (const lane of content) {
        if (lane.idx === lane.items.length) continue;
        draw(lane.title + (lane.idx ? ' CONTINUED' : ''), lane.x, y, 9, 'bold', palette.accent);
        let row = y + 7;
        while (lane.idx < lane.items.length) {
          const a = lane.items[lane.idx];
          if (row + a.gap + a.keep > bottom) break;
          if (a.number) draw(a.number, lane.x, row, 8.6, 'bold', palette.accent);
          draw(a.t, lane.textX, row, 9.4, a.weight);
          row += a.gap;
          lane.idx++;
        }
        end = Math.max(end, row);
      }
      remaining = content.some(lane => lane.idx < lane.items.length);
      if (remaining) { newPage(); y = 37; }
      else y = end + 3;
    }
    function section(title, paragraphs) {
      y = ensure(y, 11);
      draw(title, left, y, 9, 'bold', palette.accent);
      y += 6;
      for (const paragraph of paragraphs) {
        for (const line of lines(paragraph, wide, 9.2)) {
          y = ensure(y, 5); draw(line, left, y, 9.2); y += 4.6;
        }
        y += 1.5;
      }
      y += 2;
    }
    section('ALLERGEN INFORMATION', [
      ...(!recipe.reviewed ? ['Not yet reviewed. Do not rely on this recipe to decide if it is suitable for an allergy.'] : [
        ...Object.entries(recipe.allergens).map(([label, names]) => label + ': ' + names),
        'These notes describe the listed ingredients. They are not a free-from guarantee.',
      ]),
      'Check full product labels and “may contain” warnings. Substitutions and shared equipment can introduce allergens.',
    ]);
    if (recipe.notes) section("COOK’S NOTE", recipe.notes.split(/\r?\n/).filter(Boolean));
    return pdf;
  }

  if (typeof module === 'object' && module.exports) {
    module.exports = {renderRecipe, fileName};
    return;
  }
  const button = document.querySelector('[data-recipe-pdf]');
  const status = document.querySelector('[data-recipe-pdf-status]');
  const data = document.getElementById('recipe-pdf-data');
  if (!button || !status || !data) return;
  async function readAsset(file) {
    const response = await fetch(base + file, {credentials: 'same-origin'});
    if (!response.ok) throw Error('Asset unavailable');
    return new Uint8Array(await response.arrayBuffer());
  }
  const fontString = (bytes) => {
    let value = '';
    for (let i = 0; i < bytes.length; i += 8192) value += String.fromCharCode(...bytes.subarray(i, i + 8192));
    return btoa(value);
  };
  function loadEngine() {
    if (root.jspdf && root.jspdf.jsPDF) return Promise.resolve(root.jspdf.jsPDF);
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = base + 'jspdf-4.2.1.umd.min.js';
      script.onload = () => root.jspdf?.jsPDF ? resolve(root.jspdf.jsPDF) : reject(Error('PDF engine not available'));
      script.onerror = reject;
      document.head.appendChild(script);
    });
  }
  let pending;
  const load = () => pending ||= Promise.all([
    loadEngine(), readAsset('DejaVuSans.ttf'), readAsset('DejaVuSans-Bold.ttf'), readAsset('logo.png'),
  ]).catch((error) => { pending = null; throw error; });
  button.hidden = false;
  button.addEventListener('click', async () => {
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    status.hidden = false;
    status.textContent = 'Preparing your recipe PDF…';
    try {
      const recipe = JSON.parse(data.textContent);
      const [Pdf, regular, bold, logo] = await load();
      renderRecipe(recipe, Pdf, {normal: fontString(regular), bold: fontString(bold), logo}).save(fileName(recipe.title));
      status.textContent = 'Your recipe PDF is ready.';
    } catch {
      status.textContent = 'The download couldn’t be prepared. Try again or use Print recipe.';
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  });
})(typeof globalThis === 'object' ? globalThis : this);
