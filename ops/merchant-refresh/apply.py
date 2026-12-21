import os,json,base64,subprocess,pathlib,datetime
rows=json.load(open("latest.json"))
if not rows: raise ValueError("empty")
src=pathlib.Path("merchant-apply.php").read_text()
done=[]
for n in range(0,len(rows),150):
    part=[r for r in rows[n:n+150] if "error" not in r or r.get("missing")]
    if not part: continue
    result=subprocess.run(["docker","exec","-i","-e","CHIDEMOON_HELD="+os.environ.get("CHIDEMOON_HELD","0"),"chidemoon-wordpress-1","php","-d","memory_limit=1024M"],input=src.replace("__DATA__",base64.b64encode(json.dumps(part).encode()).decode()),text=True,capture_output=True,check=True,timeout=240)
    done+=json.loads(result.stdout[result.stdout.index("["):])
ids={str(x[0]) for x in done}
report={"at":datetime.datetime.now(datetime.timezone.utc).isoformat(),"total":len(rows),"applied":len(done),"skipped":{r["id"]:r.get("error","review") for r in rows if r["id"] not in ids}}
pathlib.Path("status.json").write_text(json.dumps(report))
print(report["at"],len(rows),len(done))
if len(done)<len(rows)*.95: raise SystemExit(1)
