"""Render real PHP templates against disposable data; never touch hosted recipe storage."""
import json
import hashlib
from html.parser import HTMLParser
from pathlib import Path
import shutil
import subprocess
import tempfile

SOURCE = Path(__file__).resolve().parents[1]
class Page(HTMLParser):
    def __init__(self, html):
        super().__init__(); self.ids=[]; self.h1=0; self.cards=0; self.checks=0; self.anchors=[]; self.feed(html)
    def handle_starttag(self, tag, attrs):
        a=dict(attrs)
        if 'id' in a: self.ids.append(a['id'])
        if tag=='h1': self.h1+=1
        if tag=='article' and 'recipe-card' in a.get('class','').split(): self.cards+=1
        if tag=='input' and a.get('type')=='checkbox': self.checks+=1
        if tag=='a' and a.get('href','').startswith('#'): self.anchors.append(a['href'][1:])

with tempfile.TemporaryDirectory() as directory:
    root=Path(directory)
    for file in SOURCE.glob('*.php'): shutil.copy(file,root/file.name)
    (root/'config.local.php').write_text("<?php return ['admin_password'=>'fixture-only', 'recipes_file'=>__DIR__.'/fixture.json'];")
    fixtures=[dict(id='a',slug='pasta',title='Pasta <script>alert(1)</script>',summary='Weeknight & easy',category='Dinner',cuisine='Italian',occasion='Weeknight',tags=['Quick & easy'],ingredients=['## Sauce','2 tomatoes','1 pinch salt'],method=['Chop tomatoes.','Cook the pasta.'],notes='Keep it simple.',prep_minutes=10,cook_minutes=20,servings=4,created_at='2026-10-22'),dict(id='b',slug='cake',title='Chocolate cake',summary='A favourite bake',category='Baking',cuisine='British',occasion='Party food',tags=['Vegetarian'],ingredients=['200g flour'],method=['Bake.'],prep_minutes=10,cook_minutes=40,servings=8,created_at='2026-10-21')]
    def render(file, query=None, admin=False, configured=True, recipes=fixtures):
        (root/'fixture.json').write_text(json.dumps(recipes))
        prefix=''
        if admin: prefix="session_start(); $_SESSION['recipes_admin']=true; session_write_close();"
        if not configured: (root/'config.local.php').write_text("<?php return ['recipes_file'=>__DIR__.'/fixture.json'];")
        php=prefix+"$_SERVER['REQUEST_METHOD']='GET'; $_GET=json_decode("+repr(json.dumps(query or {}))+",true); require "+repr(str(root/file))+";"
        result=subprocess.run(['php','-d','display_errors=stderr','-r',php],capture_output=True,text=True,check=True)
        assert not result.stderr,result.stderr
        html=result.stdout; page=Page(html)
        assert page.h1==1,(file,page.h1)
        assert len(page.ids)==len(set(page.ids)),page.ids
        assert all(a in page.ids for a in page.anchors),page.anchors
        assert 'Brought to you by You Batter Believe It' in html
        assert '<script>alert(1)</script>' not in html
        assert 'id="site-nav"' in html and 'Skip to main content' in html
        for field in ['cuisine','occasion','tag','tags','preset_tags[]']:
            assert 'name="'+field+'"' not in html
        assert 'class="tags-row"' not in html and 'class="shell tags-row"' not in html
        return html,page
    html,page=render('index.php'); assert page.cards==2 and 'Pasta &lt;script&gt;' in html
    assert 'data-box-open' in html and 'data-save="/recipe/pasta"' in html and 'kitchen-art tint-' in html
    html,page=render('index.php',recipes=[dict(fixtures[0],image='/uploads/dinner.webp')])
    assert 'src="/uploads/dinner.webp"' in html and 'kitchen-art tint-' not in html
    for query in [{'q':'chocolate'},{'browse':'category:Baking'},{'q':'flour'},{'q':'pasta','browse':'category:Dinner'}]:
        html,page=render('index.php',query); assert page.cards==1,query
    for query in [{'tag':'Vegetarian'},{'browse':'cuisine:Italian'},{'browse':'occasion:Party food'}]:
        html,page=render('index.php',query); assert page.cards==2,query
    html,page=render('index.php',{'q':'Italian'}); assert page.cards==0
    html,page=render('index.php',{'q':'no such dish'}); assert page.cards==0 and 'Clear filters' in html
    html,page=render('index.php',recipes=[]); assert page.cards==0 and 'recipe-book-cover' in html
    html,page=render('recipe.php',{'slug':'pasta'}); assert page.checks==2 and 'id="method"' in html and 'Print recipe' in html
    seasoning = dict(fixtures[0],ingredients=['## Sauce','Salt and black pepper','2 tomatoes','Black pepper','½ tsp dried thyme','1 tbsp olive oil'])
    html,page=render('recipe.php',{'slug':'pasta'},recipes=[seasoning])
    assert 'data-recipe-pdf hidden' in html and 'recipe-pdf-data' in html
    assert r'Pasta \u003Cscript\u003E' in html
    assert page.checks==5 and r'"recipeIngredient":["Salt and black pepper","2 tomatoes","Black pepper","\u00bd tsp dried thyme","1 tbsp olive oil"]' in html
    html,page=render('recipe.php',{'slug':'missing'}); assert '404 / Missing recipe' in html and 'recipe-pdf-data' not in html
    html,page=render('admin.php'); assert 'name="password"' in html and 'name="ingredients"' not in html
    html,page=render('admin.php',admin=True); assert 'name="ingredients"' in html and 'Publish recipe' in html
    html,page=render('admin.php',{'edit':'a'},admin=True); assert 'Save changes' in html and 'Edit recipe' in html
    cupboard=[dict(fixtures[0],id=str(i),slug='dish-'+str(i),title='Dish '+str(i)) for i in range(43)]
    html,page=render('admin.php',admin=True,recipes=cupboard)
    assert 'id="lookup"' in html and html.count('class="admin-recipe-card"')==20
    html,page=render('admin.php',{'lookup':'dinner','list_page':'3'},admin=True,recipes=cupboard)
    assert html.count('class="admin-recipe-card"')==3 and 'lookup=dinner&amp;list_page=2' in html
    html,page=render('admin.php',{'lookup':'dish 41'},admin=True,recipes=cupboard)
    assert html.count('class="admin-recipe-card"')==1 and '/admin.php?edit=41' in html
    html,page=render('admin.php',configured=False); assert 'Setup required' in html
    base = dict(fixtures[0], notes='Check every label.')
    def reviewed(row, states):
        values = [row.get('title',''),row['ingredients'],row['method'],row.get('notes',''),row.get('summary','')]
        payload = json.dumps(values,ensure_ascii=False,separators=(',',':')).encode()
        return dict(row,allergen_review={'fingerprint':hashlib.sha256(payload).hexdigest(),'states':states})
    safe = reviewed(base, {'milk':'not-listed','maize':'not-listed','tomato':'contains','pea':'check'})
    changed = dict(safe, ingredients=['2 tomatoes','250ml milk'])
    cases = [
        ({'avoid':['milk']},[safe,fixtures[1]],1),
        ({'avoid':['milk','maize']},[safe,fixtures[1]],1),
        ({'avoid':['milk','orange']},[safe,fixtures[1]],0),
        ({'avoid':['tomato']},[safe],0),
        ({'avoid':['pea']},[safe],0),
        ({'avoid':['milk']},[changed],0),
        ({'avoid':['milk','unrecognised']},[safe],0),
        ({'avoid':'milk'},[safe],0),
        ({'time':'30','q':'weeknight tomatoes'},fixtures,1),
        ({'time':'15'},fixtures,0),
        ({'browse':['Baking'],'q':['cake'],'page':['2']},fixtures,2),
    ]
    for query, sample, expected in cases:
        html,page=render('index.php',query,recipes=sample)
        assert page.cards==expected,(query,page.cards)
        if 'avoid' in query and expected==0:
            assert 'No reviewed matches' in html and 'From your filtered results' not in html
    many=[dict(fixtures[0], id=str(i), slug='recipe-'+str(i),title=f'Cookbook page item {i:02d}') for i in range(28)]
    html,page=render('index.php',{'q':'Cookbook page'},recipes=many)
    assert page.cards==24 and 'Page 1 of 2' in html and 'q=Cookbook%20page&amp;page=2' in html
    html,page=render('index.php',{'q':'Cookbook page','page':'2'},recipes=many)
    assert page.cards==4 and 'Page 2 of 2' in html
    html,page=render('recipe.php',{'slug':'pasta'},recipes=[safe])
    assert all(t in html for t in ('Allergen information','Not listed in the recipe','Check ingredients or brands','Not reviewed','Tomatoes','Cook mode','application/ld+json'))
    html,page=render('recipe.php',{'slug':'pasta'},recipes=[changed])
    assert 'Not yet reviewed.' in html and 'Not listed in the recipe' not in html
    html,page=render('index.php',{'avoid':['milk']},recipes=[safe,*many])
    assert page.cards==1 and 'Check product labels and preparation' in html
    for query, expected in [
        ({'exclude':'TOMATO'}, 1),
        ({'exclude':'tomato, flour'}, 0),
        ({'exclude':'flours','browse':'category:Baking'}, 0),
        ({'exclude':'mat'}, 2),
        ({'exclude':'tomato','avoid':['milk']}, 0),
        ({'exclude':'mushroom','avoid':['milk','orange']}, 0),
        ({'exclude':['onions']}, 0),
        ({'exclude':'aardvark,bandicoot,cicada,dormouse,echidna,finch,gecko,heron,iguana'}, 2),
        ({'exclude':'<img src=x onerror=alert(1)>'}, 2),
    ]:
        html,page=render('index.php',query,recipes=[safe,fixtures[1]])
        assert page.cards==expected,(query,page.cards)
        assert '<img src=x onerror=alert(1)>' not in html
    wording = dict(fixtures[1], ingredients=['peanut oil'], notes='Optional: spring-onion garnish')
    for term, expected in [('pea',1),('spring onions',0)]:
        html,page=render('index.php',{'exclude':term},recipes=[wording])
        assert page.cards==expected and 'Text filter active. Not an allergy check.' in html
    html,page=render('index.php',{'exclude':'coconut'},recipes=many)
    assert page.cards==24 and 'exclude=coconut&amp;page=2' in html
    html,page=render('index.php',{'exclude':'tomatoes','page':'2'},recipes=many)
    assert page.cards==0 and 'From your filtered results' not in html
    dairy = reviewed(dict(base, slug='cake2'), {'milk':'contains','gluten-cereals':'not-listed'})
    dairy['allergen_review']['diet']='vegetarian'
    vegan = reviewed(dict(base, slug='pasta2'), {'milk':'not-listed','gluten-cereals':'not-listed'})
    vegan['allergen_review']['diet']='vegan'
    gluten_check = reviewed(dict(base, slug='check'), {'milk':'not-listed','gluten-cereals':'check'})
    conflict = reviewed(dict(base, slug='conflict'), {'milk':'not-listed','egg':'contains'})
    conflict['allergen_review']['diet']='vegan'
    for query, sample, amount in [
        ({'diet':['dairy-free']},[dairy,vegan,gluten_check,fixtures[1]],2),
        ({'diet':['gluten-free']},[dairy,vegan,gluten_check,fixtures[1]],2),
        ({'diet':['vegetarian']},[dairy,vegan,fixtures[1]],2),
        ({'diet':['vegan']},[dairy,vegan,conflict],1),
        ({'diet':['vegan','gluten-free']},[dairy,vegan],1),
        ({'diet':['nut-free']},[reviewed(base, {'tree-nuts':'not-listed'}),reviewed(base, {'tree-nuts':'not-listed','peanut':'not-listed'})],1),
        ({'diet':['egg-free','soya-free','sesame-free']},[reviewed(base, {'egg':'not-listed','soya':'not-listed','sesame':'check'}),reviewed(base, {'egg':'not-listed','soya':'not-listed','sesame':'not-listed'})],1),
        ({'diet':['vegetarian','dairy-free']},[dairy,vegan],1),
        ({'diet':['vegan'],'avoid':['orange']},[vegan],0),
        ({'diet':['vegetarian'],'exclude':'tomatoes'},[vegan],0),
        ({'diet':['vegetarian']},[dict(vegan, notes='Add ham')],0),
        ({'diet':['vegetarian','unknown']},[vegan],0),
        ({'diet':'vegan'},[vegan],0),
    ]:
        html,page=render('index.php',query,recipes=sample)
        assert page.cards==amount,(query,page.cards)
        if 'gluten-free' in query['diet']:
            assert 'Coeliac UK guidance' in html
    html,_=render('recipe.php',{'slug':'pasta2'},recipes=[vegan])
    assert '<strong>Vegan</strong>.' in html and 'as written' not in html
    html,page=render('index.php',{'diet':['vegan']},recipes=[dict(vegan,id=str(i),slug=f'veg-{i}') for i in range(27)])
    assert page.cards==24 and 'diet%5B0%5D=vegan&amp;page=2' in html
    (root/"config.local.php").write_text("<?php return ['admin_password'=>'fixture-only', 'recipes_file'=>__DIR__.'/fixture.json'];")
    html,_=render('admin.php',{'edit':'a'},admin=True,recipes=[vegan])
    assert 'name="diet_style"' in html and 'value="vegan" selected' in html
    meal = dict(fixtures[0], slug='garlic-rosemary-chicken-thigh-traybake', title='Dinner traybake', category='Dinner', created_at='2026-10-20')
    drink = dict(fixtures[1], title='Newest juice', category='Drinks', created_at='2026-10-21')
    html,_=render('index.php',recipes=[drink,meal])
    assert html.index('Dinner traybake') < html.index('Newest juice')
    assert 'Eating style' in html and 'Leave out' in html and 'More ingredients to avoid' in html
    html,_=render('index.php',{'sort':'latest'},recipes=[drink,meal])
    assert html.index('Newest juice') < html.index('Dinner traybake')
    assert 'finder-drawer' in html and 'recipe-placeholder' not in html.split('class="recipe-grid"',1)[1]
    html,_=render('index.php',{'exclude':'coconut'},recipes=[vegan])
    assert 'Text filter active. Not an allergy check.' in html and 'as written' not in html
    assert '<span class="recipe-diet-tag">Vegan</span>' in html
print('Isolated page, filter and pagination checks passed, including 13 custom exclusion and 16 dietary scenarios.')

