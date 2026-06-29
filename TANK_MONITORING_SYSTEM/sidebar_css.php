* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', sans-serif; background: #eef2f7; color: #333; display: flex; min-height: 100vh; }
.sidebar { width: 210px; min-width: 210px; background: #05aaf1; display: flex; flex-direction: column; position: fixed; left: 0; top: 0; bottom: 0; box-shadow: 3px 0 12px rgba(0,0,0,0.12); z-index: 100; }
.sidebar .brand { padding: 22px 18px 16px; border-bottom: 1px solid rgba(255,255,255,0.2); }
.sidebar .brand h3 { color: #fff; font-size: 14px; font-weight: 700; line-height: 1.4; }
.sidebar .brand p  { color: rgba(255,255,255,0.65); font-size: 11px; margin-top: 3px; }
.sidebar .user-info { padding: 14px 18px; border-bottom: 1px solid rgba(255,255,255,0.2); }
.sidebar .user-info .uname { color: #fff; font-size: 13px; font-weight: 600; }
.sidebar .user-info .urole { display: inline-block; margin-top: 4px; background: rgba(255,255,255,0.2); color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; padding: 2px 8px; border-radius: 10px; }
.sidebar nav { flex: 1; padding: 14px 0; background: transparent; box-shadow: none; }
.sidebar nav a { display: flex; align-items: center; gap: 10px; color: rgba(255,255,255,0.85); padding: 12px 20px; text-decoration: none; font-size: 13px; font-weight: 500; transition: background .2s; }
.sidebar nav a:hover, .sidebar nav a.active { background: rgba(255,255,255,0.18); color: #fff; }
.sidebar .logout-section { padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.2); }
.sidebar .logout-section a { display: flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.75); text-decoration: none; font-size: 13px; transition: color .2s; }
.sidebar .logout-section a:hover { color: #fff; }
