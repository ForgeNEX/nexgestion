<?php
$projectId = (int) ($_GET['project_id'] ?? 0);
$clientId = (int) ($_GET['client_id'] ?? 0);
$canvasData = ['nodes' => [], 'links' => [], 'paths' => []];

if ($projectId > 0) {
    $stmt = $pdo->prepare('SELECT canvas_data FROM mod_wf_projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($row && !empty($row['canvas_data'])) {
        $decoded = json_decode((string) $row['canvas_data'], true);
        if (is_array($decoded)) $canvasData = $decoded;
    }
}

$jsonCanvasData = json_encode($canvasData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>

<div data-module-root="workflow_planner" class="wf-container">
<style>
[data-module-root="workflow_planner"] .wf-container{position:relative;width:100%;height:85vh;background:#f8f9fa;overflow:hidden;display:flex;flex-direction:column;border:1px solid #ddd;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
[data-module-root="workflow_planner"] .wf-toolbar{height:64px;background:#fff;border-bottom:1px solid #e0e0e0;display:flex;align-items:center;padding:0 20px;gap:10px;z-index:100;box-shadow:0 1px 3px rgba(0,0,0,0.05)}
[data-module-root="workflow_planner"] .wf-btn{border:1px solid #d0d7de;background:#fff;border-radius:6px;padding:6px 12px;font-size:13px;cursor:pointer;display:flex;align-items:center;gap:6px;transition:all 0.1s}
[data-module-root="workflow_planner"] .wf-btn:hover{background:#f6f8fa;border-color:#1b1f2326}
[data-module-root="workflow_planner"] .wf-btn.active{background:#eef2ff;border-color:#2563eb;color:#2563eb}
[data-module-root="workflow_planner"] .wf-btn-primary{background:#2563eb;color:#fff;border-color:#1e56cf}
[data-module-root="workflow_planner"] .wf-btn-primary:hover{background:#1d4ed8}
[data-module-root="workflow_planner"] .wf-color-dot{width:16px;height:16px;border-radius:50%;border:1px solid rgba(0,0,0,0.1);cursor:pointer}
[data-module-root="workflow_planner"] .wf-canvas-area{flex-grow:1;position:relative;overflow:auto;background-image:radial-gradient(#d1d1d1 1.5px,transparent 1.5px);background-size:24px 24px}
[data-module-root="workflow_planner"] .wf-stage{position:relative;width:4000px;height:3000px;min-width:100%;min-height:100%;cursor:default}
[data-module-root="workflow_planner"] .wf-stage.mode-draw{cursor:crosshair}
[data-module-root="workflow_planner"] .wf-node{position:absolute;min-width:140px;padding:12px;border-radius:8px;box-shadow:0 3px 6px rgba(0,0,0,.08);cursor:move;user-select:none;z-index:5;background:#fff;border:2px solid #ccc;transition:box-shadow 0.2s}
[data-module-root="workflow_planner"] .wf-node:hover{box-shadow:0 5px 12px rgba(0,0,0,.12)}
[data-module-root="workflow_planner"] .node-action{border-color:#2196f3;background:#e3f2fd}
[data-module-root="workflow_planner"] .node-decision{width:130px;height:130px;border-color:#fbc02d;background:#fff9c4;display:flex;align-items:center;justify-content:center;text-align:center;border-radius:12px;transform:rotate(45deg)}
[data-module-root="workflow_planner"] .node-decision > .wf-node-content{transform:rotate(-45deg)}
[data-module-root="workflow_planner"] .node-sticky{background:#fff9c4;border:1px solid #fbc02d;transform:rotate(-1deg);width:190px;min-height:160px;box-shadow:3px 3px 10px rgba(0,0,0,0.1)}
[data-module-root="workflow_planner"] .node-end{width:100px;height:100px;border-radius:50%;border-color:#f44336;background:#ffebee;display:flex;align-items:center;justify-content:center;text-align:center}
[data-module-root="workflow_planner"] .wf-node.is-link-source{box-shadow:0 0 0 2px #2563eb inset,0 0 0 3px rgba(37,99,235,0.3)}
[data-module-root="workflow_planner"] .wf-port{position:absolute;width:12px;height:12px;background:#2563eb;border:2px solid #fff;box-shadow:0 0 0 1px #1e40af;border-radius:50%;cursor:crosshair;z-index:10;opacity:0;transition:opacity 0.2s}
[data-module-root="workflow_planner"] .wf-node:hover .wf-port{opacity:1}
[data-module-root="workflow_planner"] .port-out{bottom:-6px;left:calc(50% - 6px)}
[data-module-root="workflow_planner"] .port-in{top:-6px;left:calc(50% - 6px)}
[data-module-root="workflow_planner"] .wf-svg-layer{position:absolute;top:0;left:0;width:100%;height:100%;pointer-events:auto;z-index:1}
[data-module-root="workflow_planner"] .wf-link{fill:none;stroke:#64748b;stroke-width:2;marker-end:url(#arrowhead);pointer-events:none}
[data-module-root="workflow_planner"] .wf-link-hit{fill:none;stroke:transparent;stroke-width:14;pointer-events:stroke;cursor:pointer}
[data-module-root="workflow_planner"] .wf-hand-path{fill:none;stroke:#444;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
[data-module-root="workflow_planner"] .wf-sidebar{width:320px;background:#fff;border-left:1px solid #ddd;display:flex;flex-direction:column}
[data-module-root="workflow_planner"] .wf-node-title{font-weight:600;font-size:14px;outline:none}
[data-module-root="workflow_planner"] .node-text{border:none;background:transparent;box-shadow:none;min-width:50px;padding:4px}
[data-module-root="workflow_planner"] .node-text:hover{box-shadow:0 0 0 1px #ddd}
[data-module-root="workflow_planner"] .node-text .wf-port{display:none}
[data-module-root="workflow_planner"] .wf-node.selected{box-shadow:0 0 0 2px #2563eb}
[data-module-root="workflow_planner"] .wf-floating-delete{position:absolute;background:#ef4444;color:#fff;border-radius:50%;width:24px;height:24px;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:100;box-shadow:0 2px 4px rgba(0,0,0,0.2);font-size:12px;display:none}
</style>

<div class="wf-toolbar">
    <button class="wf-btn active" id="wf-tool-select">🖱️</button>
    <button class="wf-btn" id="wf-tool-draw">✏️</button>
    <div style="width:1px;height:24px;background:#e0e0e0;margin:0 5px"></div>
    <button class="wf-btn" id="wf-add-action">🟦 Acción</button>
    <button class="wf-btn" id="wf-add-decision">🔶 Decisión</button>
    <button class="wf-btn" id="wf-add-sticky">📌 Nota</button>
    <button class="wf-btn" id="wf-add-end">🔴 Fin</button>
    <div style="flex-grow:1;"></div>
    <div class="flex items-center gap-2" id="wf-colors">
        <div class="wf-color-dot" data-color="#2563eb" style="background:#2563eb"></div>
        <div class="wf-color-dot" data-color="#f59e0b" style="background:#f59e0b"></div>
        <div class="wf-color-dot" data-color="#ef4444" style="background:#ef4444"></div>
        <div class="wf-color-dot" data-color="#10b981" style="background:#10b981"></div>
        <div class="wf-color-dot" data-color="#444444" style="background:#444444"></div>
    </div>
    <div style="width:1px;height:24px;background:#e0e0e0;margin:0 5px"></div>
    <button class="wf-btn wf-btn-primary" id="wf-save-btn"
            hx-post="router.php?view=workflow_planner_canvas&action=save_canvas<?= $projectId > 0 ? '&project_id=' . $projectId : '' ?><?= $clientId > 0 ? '&client_id=' . $clientId : '' ?>"
            hx-vals='js:{data: wfPlanner.serialize()}' hx-target="#wf-status" hx-swap="innerHTML">💾 Guardar</button>
    <div id="wf-status" class="small px-2"></div>
</div>

<div style="display:flex;flex-grow:1;overflow:hidden;min-height:0;position:relative;">
    <div class="wf-canvas-area" id="wf-canvas">
        <div class="wf-stage" id="wf-stage" style="transform-origin: 0 0;">
            <svg class="wf-svg-layer" id="wf-svg">
                <defs>
                    <marker id="arrowhead" markerWidth="10" markerHeight="7" refX="9" refY="3.5" orientation="auto">
                        <polygon points="0 0, 10 3.5, 0 7" fill="#64748b"/>
                    </marker>
                </defs>
                <g id="wf-paths-group"></g>
                <g id="wf-links-group"></g>
            </svg>
        </div>
    </div>
    <div id="wf-delete-btn" class="wf-floating-delete">🗑️</div>
    <div class="wf-sidebar">
        <div style="padding:15px;border-bottom:1px solid #eee;"><h5>Colaboración</h5></div>
        <div id="wf-comments" style="flex-grow:1;overflow-y:auto;padding:15px;">
            <p class="text-muted small">Herramientas:<br>🖱️ Seleccionar y mover.<br>✏️ Dibujo libre.<br>🔗 Conexión: clic en punto origen y luego destino.</p>
        </div>
        <div style="padding:15px;border-top:1px solid #eee;">
            <textarea class="form-control form-control-sm" placeholder="Añadir comentario..." id="wf-comment-input"></textarea>
            <button class="btn btn-primary btn-sm mt-2 w-100" id="wf-send-comment">Enviar</button>
        </div>
    </div>
</div>

<script>
(function(){
const stage=document.getElementById('wf-stage');
const svg=document.getElementById('wf-svg');
const pathsGroup=document.getElementById('wf-paths-group');
const linksGroup=document.getElementById('wf-links-group');

const initialData=<?= $jsonCanvasData ?>||{};
let nodes=Array.isArray(initialData.nodes)?initialData.nodes:[];
let links=Array.isArray(initialData.links)?initialData.links:[];
let paths=Array.isArray(initialData.paths)?initialData.paths:[];

let currentMode='select'; // select | draw
let currentColor='#444444';
let isDrawing=false, currentPathPoints=[];
let draggingNode=null, linkingNode=null, movedDuringDrag=false;
let offset={x:0,y:0};
let zoomScale=1;
let selectedId=null, selectedType=null; // node | link | path

const comments=document.getElementById('wf-comments');
const deleteBtn=document.getElementById('wf-delete-btn');

function esc(t){return String(t||'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]);}
function getPt(el){
    const s=stage.getBoundingClientRect(),r=el.getBoundingClientRect();
    return{
        x:((r.left-s.left)/zoomScale)+(r.width/(2*zoomScale)),
        y:((r.top-s.top)/zoomScale)+(r.height/(2*zoomScale))
    };
}

window.wfPlanner={
addNode:function(type){const id='n'+Date.now();nodes.push({id:id,type:type,x:150/zoomScale,y:150/zoomScale,title:type==='decision'?'¿Viable?':'Nuevo...',color:currentColor});this.render();},
setMode:function(m){currentMode=m;stage.className='wf-stage mode-'+m;document.querySelectorAll('.wf-toolbar .wf-btn').forEach(b=>b.classList.remove('active'));document.getElementById('wf-tool-'+m)?.classList.add('active');},
zoomIn:function(){this.setZoom(zoomScale+0.1);},
zoomOut:function(){this.setZoom(zoomScale-0.1);},
setZoom:function(s){
    zoomScale=Math.max(0.2,Math.min(3,s));
    stage.style.transform=`scale(${zoomScale})`;
    this.updateDeletePos();
},
render:function(){
    stage.querySelectorAll('.wf-node').forEach(n=>n.remove());
    nodes.forEach(node=>{
        const el=document.createElement('div');
        el.className='wf-node node-'+node.type + (selectedId===node.id?' selected':'');
        el.id=node.id;
        el.style.left=node.x+'px';el.style.top=node.y+'px';
        if(node.color && node.type !== 'sticky') el.style.borderColor = node.color;
        
        el.innerHTML='<div class="wf-node-content"><div contenteditable="true" class="p-1 wf-node-title">'+esc(node.title)+'</div></div>' +
                     '<div class="wf-port port-out" data-node-id="'+esc(node.id)+'"></div>' +
                     '<div class="wf-port port-in" data-node-id="'+esc(node.id)+'"></div>';
        
        el.onmousedown=(e)=>{
            if(currentMode !== 'select') window.wfPlanner.setMode('select');
            selectedId=node.id;selectedType='node';window.wfPlanner.updateDeletePos();
            window.wfPlanner.render();
            
            if(e.target.contentEditable==='true'||e.target.classList.contains('wf-port')) return;
            const sr=stage.getBoundingClientRect();
            draggingNode=node;movedDuringDrag=false;
            offset.x=(e.clientX-sr.left)/zoomScale - node.x;
            offset.y=(e.clientY-sr.top)/zoomScale - node.y;
            e.preventDefault();
        };
        stage.appendChild(el);
    });
    this.renderLinks();
    this.renderPaths();
    this.updateDeletePos();
},
renderLinks:function(){
    linksGroup.innerHTML='';
    links.forEach((link,idx)=>{
        const f=document.getElementById(link.from),t=document.getElementById(link.to);
        if(!f||!t)return;
        const out=f.querySelector('.port-out'),inn=t.querySelector('.port-in');
        if(!out||!inn)return;
        const fp=getPt(out),tp=getPt(inn);
        const d='M '+fp.x+' '+fp.y+' C '+fp.x+' '+(fp.y+60)+', '+tp.x+' '+(tp.y-60)+', '+tp.x+' '+tp.y;
        const p=document.createElementNS('http://www.w3.org/2000/svg','path');
        p.setAttribute('d',d);p.setAttribute('class','wf-link'+(selectedId==='l'+idx?' selected':''));
        linksGroup.appendChild(p);
        const h=document.createElementNS('http://www.w3.org/2000/svg','path');
        h.setAttribute('d',d);h.setAttribute('class','wf-link-hit');
        h.onmousedown=(e)=>{
            selectedId='l'+idx;selectedType='link';window.wfPlanner.render();
            e.stopPropagation();
        };
        linksGroup.appendChild(h);
    });
},
renderPaths:function(){
    pathsGroup.innerHTML='';
    paths.forEach((path,idx)=>{
        const p=document.createElementNS('http://www.w3.org/2000/svg','path');
        p.setAttribute('d',path.d);p.setAttribute('class','wf-hand-path'+(selectedId==='p'+idx?' selected':''));
        p.setAttribute('stroke',path.color||'#444');
        p.style.cursor='pointer';
        p.onmousedown=(e)=>{
            selectedId='p'+idx;selectedType='path';window.wfPlanner.render();
            e.stopPropagation();
        };
        pathsGroup.appendChild(p);
    });
},
updateDeletePos:function(){
    if(!selectedId){deleteBtn.style.display='none';return;}
    deleteBtn.style.display='flex';
    if(selectedType==='node'){
        const el=document.getElementById(selectedId);
        if(el){
            const r=el.getBoundingClientRect(), sr=document.getElementById('wf-canvas').getBoundingClientRect();
            deleteBtn.style.left=(r.right-sr.left+5)+'px';deleteBtn.style.top=(r.top-sr.top-10)+'px';
        }
    } else {
        deleteBtn.style.left='20px';deleteBtn.style.top='80px';
    }
},
deleteSelected:function(){
    if(!selectedId)return;
    if(selectedType==='node'){nodes=nodes.filter(n=>n.id!==selectedId);links=links.filter(l=>l.from!==selectedId&&l.to!==selectedId);}
    else if(selectedType==='link'){links.splice(parseInt(selectedId.substring(1)),1);}
    else if(selectedType==='path'){paths.splice(parseInt(selectedId.substring(1)),1);}
    selectedId=null;this.render();
},
serialize:function(){return JSON.stringify({nodes:nodes,links:links,paths:paths});}
};

stage.onmousedown=(e)=>{
    const sr=stage.getBoundingClientRect();
    const x=(e.clientX-sr.left)/zoomScale, y=(e.clientY-sr.top)/zoomScale;
    
    if(currentMode==='draw'){
        isDrawing=true;currentPathPoints=[{x,y}];
        const p=document.createElementNS('http://www.w3.org/2000/svg','path');
        p.setAttribute('class','wf-hand-path');p.setAttribute('stroke',currentColor);
        p.id='active-path';pathsGroup.appendChild(p);
    } else if(e.target.classList.contains('wf-port')){
        linkingNode=e.target.dataset.nodeId;
        e.preventDefault();
    } else if(e.target===stage||e.target===svg||e.target.id==='wf-paths-group'){
        selectedId=null;window.wfPlanner.render();
    }
};

window.addEventListener('mousemove',e=>{
    const sr=stage.getBoundingClientRect();
    const x=(e.clientX-sr.left)/zoomScale, y=(e.clientY-sr.top)/zoomScale;

    if(isDrawing){
        currentPathPoints.push({x,y});
        const d='M '+currentPathPoints.map(p=>p.x+' '+p.y).join(' L ');
        document.getElementById('active-path')?.setAttribute('d',d);
    } else if(draggingNode){
        draggingNode.x=Math.max(0,x-offset.x);draggingNode.y=Math.max(0,y-offset.y);
        const el=document.getElementById(draggingNode.id);
        if(el){el.style.left=draggingNode.x+'px';el.style.top=draggingNode.y+'px';}
        movedDuringDrag=true;window.wfPlanner.renderLinks();
        window.wfPlanner.updateDeletePos();
    }
});

window.addEventListener('keydown',e=>{
    if((e.key==='Delete'||e.key==='Backspace')&&selectedId&&document.activeElement.tagName!=='TEXTAREA'&&document.activeElement.contentEditable!=='true'){
        window.wfPlanner.deleteSelected();
    }
});
deleteBtn.onclick=()=>window.wfPlanner.deleteSelected();

document.getElementById('wf-canvas').onwheel=(e)=>{
    if(e.ctrlKey){e.preventDefault();if(e.deltaY<0)wfPlanner.zoomIn();else wfPlanner.zoomOut();}
};

window.addEventListener('mouseup',e=>{
    if(isDrawing){
        isDrawing=false;
        const d=document.getElementById('active-path')?.getAttribute('d');
        if(d){paths.push({d:d,color:currentColor});}
        document.getElementById('active-path')?.remove();
        window.wfPlanner.renderPaths();
    } else if(linkingNode){
        const target=e.target.closest('.wf-node');
        if(target && target.id!==linkingNode){
            if(!links.some(l=>l.from===linkingNode&&l.to===target.id)){
                links.push({from:linkingNode,to:target.id});
                window.wfPlanner.renderLinks();
            }
        }
        linkingNode=null;
    }
    draggingNode=null;
});

stage.addEventListener('focusout',e=>{
    const t=e.target.closest('.wf-node-title');if(!t)return;
    const n=t.closest('.wf-node');if(!n)return;
    const node=nodes.find(x=>x.id===n.id);if(node)node.title=t.innerText;
});

document.getElementById('wf-tool-select').onclick=()=>window.wfPlanner.setMode('select');
document.getElementById('wf-tool-draw').onclick=()=>window.wfPlanner.setMode('draw');
document.getElementById('wf-add-action').onclick=()=>window.wfPlanner.addNode('action');
document.getElementById('wf-add-decision').onclick=()=>window.wfPlanner.addNode('decision');
document.getElementById('wf-add-sticky').onclick=()=>window.wfPlanner.addNode('sticky');
document.getElementById('wf-add-end').onclick=()=>window.wfPlanner.addNode('end');

document.querySelectorAll('.wf-color-dot').forEach(d=>{
    d.onclick=()=>{
        currentColor=d.dataset.color;
        document.querySelectorAll('.wf-color-dot').forEach(x=>x.style.transform='scale(1)');
        d.style.transform='scale(1.3)';
        // Al tocar un color, activamos automáticamente el modo lápiz
        window.wfPlanner.setMode('draw');
    };
});

// Doble clic en el canvas para crear nodo de texto
stage.ondblclick=(e)=>{
    if(e.target!==stage&&e.target!==svg&&e.target.id!=='wf-paths-group'&&e.target.id!=='wf-links-group') return;
    const sr=stage.getBoundingClientRect();
    const x=e.clientX-sr.left, y=e.clientY-sr.top;
    const id='n'+Date.now();
    nodes.push({id:id,type:'text',x:x-25,y:y-10,title:'Escribe...',color:currentColor});
    window.wfPlanner.render();
    // Poner el foco en el nuevo nodo
    setTimeout(()=>{
        const el=document.getElementById(id)?.querySelector('.wf-node-title');
        if(el){el.focus();document.execCommand('selectAll',false,null);}
    },50);
};

window.wfPlanner.render();
})();
</script>
</div>
