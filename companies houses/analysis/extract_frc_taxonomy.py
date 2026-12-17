import csv, re, xml.etree.ElementTree as ET
from pathlib import Path
from urllib.parse import unquote

BASE=Path(r"C:\xampp\htdocs\companies-house-gateway\companies houses\FRC-2027-Taxonomy-v1.0.0\FRC-2027-Taxonomy-v1.0.0")
ENTRY=BASE/"FRS-102"/"2027-01-01"/"FRS-102-2027-01-01.xsd"
OUT=Path(r"C:\xampp\htdocs\companies-house-gateway\companies houses\analysis")
OUT.mkdir(parents=True,exist_ok=True)
XS="{http://www.w3.org/2001/XMLSchema}"; XL="{http://www.w3.org/1999/xlink}"; XBRLDT="{http://xbrl.org/2005/xbrldt}"
def local(t): return t.rsplit("}",1)[-1] if "}" in t else t
errors=[]; schemas=[]; lbs=[]; seen_s=set(); seen_l=set()
def parse(p):
    try: return ET.parse(p).getroot()
    except Exception as e: errors.append(f"XML error {p}: {e}"); return None
def resolve(src,href):
    href=unquote(href.split("#",1)[0])
    if not href or re.match(r"^[A-Za-z][A-Za-z0-9+.-]*://",href): return None
    p=(src.parent/href).resolve()
    try: p.relative_to(BASE.resolve())
    except Exception: return None
    return p if p.exists() else None
def addlb(p):
    p=p.resolve()
    if p not in seen_l: seen_l.add(p); lbs.append(p)
def walkschema(p):
    p=p.resolve()
    if p in seen_s:return
    seen_s.add(p); root=parse(p)
    if root is None:return
    schemas.append(p)
    for e in root.iter():
        n=local(e.tag)
        if n in ("import","include","redefine","override") and e.attrib.get("schemaLocation"):
            q=resolve(p,e.attrib["schemaLocation"])
            if q and q.suffix.lower()==".xsd": walkschema(q)
        if n=="linkbaseRef" and e.attrib.get(XL+"href"):
            q=resolve(p,e.attrib[XL+"href"])
            if q:addlb(q)
walkschema(ENTRY)
core=BASE/"fr"/"2027-01-01"/"core"
for n in ["frc-core-2027-01-01-label.xml","frc-core-2027-01-01-presentation.xml","frc-core-2027-01-01-definition.xml","frc-core-2027-01-01-calculation.xml"]:
    if (core/n).exists():addlb(core/n)
for p in BASE.rglob("*label.xml"):
    if "2027-01-01" in str(p): addlb(p)
roles=[]
concepts={}
for p in schemas:
    root=parse(p)
    if root is None:continue
    for e in root.iter():
        if local(e.tag) in ("roleType","arcroleType"):
            roles.append({"source_file":str(p.relative_to(BASE)),"kind":local(e.tag),"id":e.attrib.get("id",""),"roleURI":e.attrib.get("roleURI",e.attrib.get("arcroleURI","")),"definition":" ".join((x.text or "").strip() for x in e if local(x.tag)=="definition")})
    ns=root.attrib.get("targetNamespace","")
    for e in root.findall(XS+"element"):
        name=e.attrib.get("name")
        if not name:continue
        doc=" ".join((x.text or "").strip() for x in e.findall(".//"+XS+"documentation"))
        concepts[(ns,name)]={"namespace":ns,"name":name,"id":e.attrib.get("id",""),"type":e.attrib.get("type",""),"substitutionGroup":e.attrib.get("substitutionGroup",""),"abstract":e.attrib.get("abstract",""),"nillable":e.attrib.get("nillable",""),"periodType":e.attrib.get("{http://www.xbrl.org/2003/instance}periodType",""),"balance":e.attrib.get("{http://www.xbrl.org/2003/instance}balance",""),"documentation":doc,"schema_file":str(p.relative_to(BASE))}
labels={}; rels=[]
for p in lbs:
    root=parse(p)
    if root is None:continue
    for e in root.iter():
        if local(e.tag) in ("roleType","arcroleType"):
            roles.append({"source_file":str(p.relative_to(BASE)),"kind":local(e.tag),"id":e.attrib.get("id",""),"roleURI":e.attrib.get("roleURI",e.attrib.get("arcroleURI","")),"definition":" ".join((x.text or "").strip() for x in e if local(x.tag)=="definition")})
    for link in root.iter():
        if local(link.tag) not in ("labelLink","presentationLink","calculationLink","definitionLink"):continue
        locs={}; resources={}
        for e in list(link):
            n=local(e.tag)
            if n=="loc":
                href=e.attrib.get(XL+"href",""); frag=href.split("#",1)[-1]
                locs[e.attrib.get(XL+"label","")]={"href":href,"concept":frag.split("_",1)[-1] if "_" in frag else frag,"fragment":frag}
            elif n=="label":
                resources.setdefault(e.attrib.get(XL+"label",""),[]).append({"text":"".join(e.itertext()).strip(),"role":e.attrib.get(XL+"role",""),"lang":e.attrib.get("{http://www.w3.org/XML/1998/namespace}lang","")})
        for e in list(link):
            n=local(e.tag); fr=e.attrib.get(XL+"from",""); to=e.attrib.get(XL+"to","")
            if n=="labelArc":
                loc=locs.get(fr,{}); res=resources.get(to,{})
                if loc.get("fragment"):
                    for res in resources.get(to,[]): labels.setdefault(loc["fragment"],[]).append({"label":res.get("text",""),"role":res.get("role",""),"lang":res.get("lang","")})
            elif n in ("presentationArc","calculationArc","definitionArc"):
                a=locs.get(fr,{}); b=locs.get(to,{})
                rels.append({"relationship_type":n.replace("Arc",""),"role":link.attrib.get(XL+"role",""),"parent_href":a.get("href",""),"parent_concept":a.get("concept",""),"child_href":b.get("href",""),"child_concept":b.get("concept",""),"order":e.attrib.get("order",""),"weight":e.attrib.get("weight",""),"preferred_label":e.attrib.get("preferredLabel",""),"target_role":e.attrib.get(XBRLDT+"targetRole",""),"context_element":e.attrib.get(XBRLDT+"contextElement",""),"closed":e.attrib.get(XBRLDT+"closed",""),"usable":e.attrib.get(XBRLDT+"usable",""),"source_file":str(p.relative_to(BASE))})
def write(name,rows,fields):
    with open(OUT/name,"w",newline="",encoding="utf-8-sig") as f:
        w=csv.DictWriter(f,fieldnames=fields,extrasaction="ignore");w.writeheader();w.writerows(rows)
out=[]
for c in concepts.values():
    candidates=[c["id"],c["name"]]
    labs=[x for k in candidates if k for x in labels.get(k,[])]
    c["standard_label"]=next((x["label"] for x in labs if x["lang"].startswith("en") and "standard" in x["role"].lower()),"")
    if not c["standard_label"]:c["standard_label"]=next((x["label"] for x in labs if x["lang"].startswith("en")),"")
    c["all_labels"]=" || ".join(dict.fromkeys(x["label"] for x in labs if x["label"]))
    out.append(c)
write("04-frc-2027-core-concept-dictionary.csv",out,["namespace","name","id","standard_label","all_labels","type","substitutionGroup","abstract","nillable","periodType","balance","documentation","schema_file"])
fields=["relationship_type","role","parent_href","parent_concept","child_href","child_concept","order","weight","preferred_label","target_role","context_element","closed","usable","source_file"]
for kind,num in [("presentation","05"),("calculation","06"),("definition","07")]:
    write(num+"-frs102-2027-"+kind+"-relationships.csv",[r for r in rels if r["relationship_type"]==kind],fields)
write("09-taxonomy-role-definitions.csv",roles,["source_file","kind","id","roleURI","definition"])
write("10-taxonomy-linked-files.csv",[{"file_type":"schema","path":str(p.relative_to(BASE))} for p in schemas]+[{"file_type":"linkbase","path":str(p.relative_to(BASE))} for p in lbs],["file_type","path"])
counts={k:sum(1 for r in rels if r["relationship_type"]==k) for k in ("presentation","calculation","definition")}
summary=["# FRC 2027 FRS-102 taxonomy extraction summary","",f"Entry point: {ENTRY.relative_to(BASE)}",f"Local schemas traversed: {len(schemas)}",f"Linkbases parsed: {len(lbs)}",f"Concept declarations extracted: {len(out)}",f"Presentation relationships: {counts['presentation']}",f"Calculation relationships: {counts['calculation']}",f"Definition relationships: {counts['definition']}",f"Role definitions: {len(roles)}","","Scope: local imports/includes and linkbaseRef links from the FRS-102 entry point, plus FRC core label/presentation/definition linkbases. External schema URLs were not downloaded. Empty relationship CSV means no matching arcs were found in this extracted scope; it does not prove absence across every taxonomy package.","","Parse errors:"]+([f"- {e}" for e in errors] or ["- None"])
(OUT/"08-taxonomy-extraction-summary.md").write_text("\n".join(summary)+"\n",encoding="utf-8")
print("\n".join(summary))
print("OUTPUTS")
for p in sorted(OUT.glob("0[4-9]-*")):print(p.name,p.stat().st_size,"bytes")


