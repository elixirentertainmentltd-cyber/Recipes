const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const dir = path.join(__dirname, '../assets/recipe-pdf');
const {renderRecipe, fileName} = require(path.join(dir, 'download.js'));
const ctx = vm.createContext({
  console, TextEncoder, TextDecoder, Uint8Array, ArrayBuffer, atob, btoa, Blob, URL, navigator: {userAgent: 'Recipe PDF smoke test'},
  setTimeout, clearTimeout,
});
vm.runInContext('window = self = globalThis;', ctx);
vm.runInContext(fs.readFileSync(path.join(dir,'jspdf-4.2.1.umd.min.js'), 'utf-8'), ctx);
const fixtures = {
  title: 'Celeriac and Apple Soup with Crispy Chickpeas',
  summary: 'Silky soup with a crunchy topping.',
  ingredients: [{heading:true,text:'For the soup'},{text:'600 g celeriac'},{text:'⅓ tsp thyme'},{text:'1½ tsp paprika'},{text:'2 tart apples'}],
  method: ['Roast at 220°C until crisp.', 'Simmer until tender. Blend and serve.'],
  notes: 'Scatter chickpeas over the soup at the last minute.',
  prep:15,cook:40,total:55,serves:'4',reviewed:true,allergens:{'Listed in the recipe':'Celery'},
  url:'https://youbatterbelieveit.co.uk/recipe/soup',
};
const assets = {
  normal: fs.readFileSync(path.join(dir,'DejaVuSans.ttf')).toString('base64'),
  bold: fs.readFileSync(path.join(dir,'DejaVuSans-Bold.ttf')).toString('base64'),
  logo: fs.readFileSync(path.join(dir,'logo.png')),
};
function render(data, expectedPages) {
  const doc = renderRecipe(data, ctx.jspdf.jsPDF, assets);
  const pages = doc.getNumberOfPages();
  assert.ok(pages >= expectedPages[0] && pages <= expectedPages[1], String(pages));
  const pdf = Buffer.from(doc.output('arraybuffer'));
  assert.ok(pdf.subarray(0,5).equals(Buffer.from('%PDF-')));
  return pdf;
}
assert.equal(fileName('Crème brûlée & ginger!'),'creme-brulee-ginger.pdf');
const standard = render(fixtures, [1,1]);
const long = render({...fixtures, reviewed:false, allergens:{}, ingredients:Array.from({length:82}, (_,i)=>({text:`${i+1} g of chopped vegetables`})),method:Array.from({length:49},(_,i)=>`Step ${i+1}: Put the prepared vegetables in a pan, stir thoroughly and bring to a simmer before adding the seasoning.`)}, [3,6]);
function extract(pdf) { return execFileSync('pdftotext',['-','-'],{input:pdf,encoding:'utf8'}); }
const shortText = extract(standard);
for(const word of ['Celeriac and Apple Soup','⅓ tsp thyme','1½ tsp paprika','220°C','Celery','TOTAL 55 MIN','COOK’S NOTE']) assert.ok(shortText.includes(word),word);
const longText = extract(long);
for(const word of ['82 g of chopped vegetables','Step 49:','Not yet reviewed']) assert.ok(longText.includes(word),word);
if(process.env.RECIPE_PDF_PROOF) fs.writeFileSync(process.env.RECIPE_PDF_PROOF, standard);
console.log('Recipe PDFs: single-page and multipage layouts, Unicode, complete ingredients and method, allergen states.');
