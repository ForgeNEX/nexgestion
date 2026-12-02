import React, { useMemo, useRef, useState } from "react";
import { createRoot } from "react-dom/client";
import { Excalidraw } from "@excalidraw/excalidraw";
import "@excalidraw/excalidraw/index.css";

function normalizeScene(raw, viewOnly = false) {
  if (!raw || typeof raw !== "object") return null;
  const elements = Array.isArray(raw.elements) ? raw.elements : [];
  const appStateSource = raw.appState && typeof raw.appState === "object" ? raw.appState : {};
  const appState = { ...appStateSource };
  if (!(appState.collaborators instanceof Map)) {
    if (Array.isArray(appState.collaborators)) {
      appState.collaborators = new Map(appState.collaborators);
    } else if (appState.collaborators && typeof appState.collaborators === "object") {
      appState.collaborators = new Map(Object.entries(appState.collaborators));
    } else {
      appState.collaborators = new Map();
    }
  }
  appState.viewModeEnabled = !!viewOnly;
  appState.zenModeEnabled = false;
  appState.gridModeEnabled = false;
  const files = raw.files && typeof raw.files === "object" ? raw.files : {};
  return { elements, appState, files };
}

function WhiteboardApp({ initialScene, initialTitle, initialBoardId, onSave, onExit, viewOnly = false }) {
  const apiRef = useRef(null);
  const autosaveTimerRef = useRef(null);
  const lastSavedHashRef = useRef("");
  const isSavingRef = useRef(false);
  const [title, setTitle] = useState(initialTitle || "");
  const [boardId, setBoardId] = useState(Number(initialBoardId || 0));
  const [ready, setReady] = useState(false);
  const [saveStatus, setSaveStatus] = useState("listo");
  const [libraryStatus, setLibraryStatus] = useState("");
  const parsedInitialData = useMemo(() => normalizeScene(initialScene, viewOnly), [initialScene, viewOnly]);

  const buildPayload = () => {
    if (!apiRef.current) return;
    const elements = apiRef.current.getSceneElementsIncludingDeleted();
    const appState = apiRef.current.getAppState();
    const files = apiRef.current.getFiles();
    const scene = { elements, appState, files };
    return {
      id: Number(boardId || 0),
      title: String(title || "").trim(),
      scene,
    };
  };

  const payloadHash = (payload) => {
    try {
      return JSON.stringify(payload || {});
    } catch (_) {
      return "";
    }
  };

  const doSave = async (force = false) => {
    if (viewOnly || !ready || !apiRef.current || isSavingRef.current) return;
    const payload = buildPayload();
    if (!payload) return;
    const hash = payloadHash(payload);
    if (!force && hash !== "" && hash === lastSavedHashRef.current) {
      setSaveStatus("guardado");
      return;
    }
    isSavingRef.current = true;
    setSaveStatus("guardando");
    try {
      const result = await onSave(payload, { silent: true });
      const nextId = Number(result && result.id ? result.id : 0);
      if (nextId > 0 && nextId !== boardId) setBoardId(nextId);
      if (hash !== "") lastSavedHashRef.current = hash;
      setSaveStatus("guardado");
    } catch (_) {
      setSaveStatus("error");
    } finally {
      isSavingRef.current = false;
    }
  };

  const handleExit = async () => {
    if (!viewOnly && (saveStatus === "pendiente" || saveStatus === "error")) {
      const wantSave = window.confirm("Hay cambios pendientes. ¿Guardar antes de salir?");
      if (wantSave) {
        await doSave(true);
      }
    }
    onExit();
  };

  React.useEffect(() => {
    if (viewOnly || !ready || !apiRef.current) return;
    const libs = Array.isArray(window.__WB_LIBRARIES__) ? window.__WB_LIBRARIES__ : [];
    if (libs.length === 0) return;
    let cancelled = false;
    const load = async () => {
      setLibraryStatus("Cargando librerías...");
      try {
        const allItems = [];
        for (const lib of libs) {
          const url = String(lib && lib.url ? lib.url : "").trim();
          if (!url) continue;
          const rsp = await fetch(url, { credentials: "same-origin" });
          if (!rsp.ok) continue;
          const text = await rsp.text();
          let parsed = null;
          try {
            parsed = JSON.parse(text);
          } catch (_) {
            parsed = null;
          }
          if (!parsed || typeof parsed !== "object") continue;
          const items = Array.isArray(parsed.libraryItems) ? parsed.libraryItems : (Array.isArray(parsed) ? parsed : []);
          if (items.length > 0) allItems.push(...items);
        }
        if (cancelled) return;
        if (allItems.length > 0) {
          await apiRef.current.updateLibrary({
            libraryItems: allItems,
            merge: true,
          });
          setLibraryStatus(`Librerías: ${allItems.length} ítems`);
        } else {
          setLibraryStatus("Sin librerías locales");
        }
      } catch (_) {
        if (!cancelled) setLibraryStatus("Error cargando librerías");
      }
    };
    void load();
    return () => {
      cancelled = true;
    };
  }, [ready]);

  React.useEffect(() => {
    if (!ready || !apiRef.current) return;
    const markDirty = () => {
      if (isSavingRef.current) return;
      setSaveStatus("pendiente");
    };
    const unsubs = [];
    try {
      const unsub = apiRef.current.onChange(() => markDirty());
      if (typeof unsub === "function") unsubs.push(unsub);
    } catch (_) {}
    autosaveTimerRef.current = setInterval(() => {
      if (saveStatus === "pendiente") {
        void doSave(false);
      }
    }, 6000);
    return () => {
      if (autosaveTimerRef.current) clearInterval(autosaveTimerRef.current);
      autosaveTimerRef.current = null;
      unsubs.forEach((fn) => {
        try { fn(); } catch (_) {}
      });
    };
  }, [ready, saveStatus, title, viewOnly]);

  React.useEffect(() => {
    if (!ready || !apiRef.current) return;
    const initial = buildPayload();
    const hash = payloadHash(initial);
    if (hash !== "") lastSavedHashRef.current = hash;
    setSaveStatus("guardado");
  }, [ready]);

  React.useEffect(() => {
    if (!viewOnly || !ready || !apiRef.current) return;
    const els = parsedInitialData && Array.isArray(parsedInitialData.elements) ? parsedInitialData.elements : [];
    if (els.length === 0) return;
    const t = setTimeout(() => {
      try {
        apiRef.current.scrollToContent(els, {
          fitToContent: true,
          animate: false,
          duration: 0,
          offsetTop: 24,
          offsetBottom: 24,
          offsetLeft: 24,
          offsetRight: 24,
        });
      } catch (_) {}
    }, 40);
    return () => clearTimeout(t);
  }, [viewOnly, ready, parsedInitialData]);

  const statusLabel = {
    listo: "Listo",
    pendiente: "Cambios pendientes",
    guardando: "Guardando...",
    guardado: "Guardado",
    error: "Error al guardar",
  }[saveStatus] || "Listo";

  const statusColor = {
    listo: "#475569",
    pendiente: "#b45309",
    guardando: "#0369a1",
    guardado: "#15803d",
    error: "#b91c1c",
  }[saveStatus] || "#475569";

  return (
    <div style={{ position: "fixed", inset: 0, zIndex: 80, background: "#f5f6fb" }}>
      <div style={{ position: "absolute", inset: 0 }}>
        <Excalidraw
          theme="light"
          langCode="es-ES"
          viewModeEnabled={!!viewOnly}
          zenModeEnabled={false}
          initialData={parsedInitialData || undefined}
          excalidrawAPI={(api) => {
            apiRef.current = api;
            setReady(!!api);
          }}
          libraryReturnUrl={window.location.href}
          UIOptions={{
            canvasActions: {
              loadScene: false,
              saveAsImage: true,
              saveToActiveFile: false,
              toggleTheme: false,
              clearCanvas: true,
            },
          }}
        />
      </div>
      <div style={{ position: "absolute", right: 20, bottom: 20, zIndex: 210, display: "flex", gap: 8, alignItems: "center" }}>
        {libraryStatus ? (
          <span style={{ fontSize: 12, fontWeight: 700, color: "#334155", background: "rgba(255,255,255,.92)", border: "1px solid rgba(148,163,184,.3)", borderRadius: 10, padding: "8px 10px" }}>
            {libraryStatus}
          </span>
        ) : null}
        {!viewOnly ? (
          <span style={{ fontSize: 12, fontWeight: 700, color: statusColor, background: "rgba(255,255,255,.92)", border: "1px solid rgba(148,163,184,.3)", borderRadius: 10, padding: "8px 10px" }}>
            {statusLabel}
          </span>
        ) : null}
        {!viewOnly ? (
          <button type="button" onClick={handleExit} style={{ border: "1px solid rgba(148,163,184,.35)", borderRadius: 10, padding: "8px 12px", background: "#fff", fontWeight: 700 }}>
            Salir
          </button>
        ) : null}
      </div>
    </div>
  );
}

window.WhiteboardsExcalidraw = {
  mount: function mount(target, options = {}) {
    if (!target) throw new Error("Target requerido para montar Excalidraw");
    const root = createRoot(target);
    root.render(
      <WhiteboardApp
        initialScene={options.initialScene || null}
        initialTitle={options.initialTitle || ""}
        initialBoardId={options.initialBoardId || 0}
        onSave={options.onSave || (async () => {})}
        onExit={options.onExit || (() => {})}
        viewOnly={!!options.viewOnly}
      />
    );
    return {
      unmount: () => root.unmount(),
    };
  },
};
