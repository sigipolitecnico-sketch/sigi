# Sistema de Diseño y Reglas Visuales — SIGI (Estándar Aprobado)

Directrices visuales obligatorias para **todos los módulos de SIGI**.  
**Referencia canónica implementada y aprobada:** revisar siempre `resources/js/pages/GestionTalleres/Index.tsx` (portada de módulo) y `resources/js/pages/GestionTalleres/Listado/Index.tsx` (subpágina operativa); el diseño nació en Bienes Patrimoniales, hoy sistema aparte que conserva el mismo estándar, antes de diseñar o refactorizar otro módulo.

---

## 1. Reglas Visuales Estrictas (Cero Excepciones)

1. **PROHIBIDOS los íconos encerrados en cajas o cuadrados de colores:**
   - Jamás envolver íconos en recuadros de color (`bg-wine rounded-lg`, `bg-info-soft border rounded-xl`, círculos con borde en esquinas, etc.), ni en la barra lateral, ni en encabezados, ni en tarjetas, ni en el Login.
   - Usar únicamente **íconos de trazo limpio y directo (`lucide-react`)** sin caja alrededor (`strokeWidth={1.45}` a `1.75`).
   - Prohibido usar emojis.
2. **Menos texto, cero saturación:**
   - Prohibido poner párrafos largos de bienvenida o subtítulos explicativos extensos debajo de los títulos (`SigiPageHeader`). Títulos cortos, directos y limpios en `Inter` (`font-sans`, cero tipografía tipo periódico `Source Serif`).
3. **Una sola navegación (prohibidas las barras horizontales duplicadas de pestañas):**
   - Las secciones de cada módulo viven en el árbol de `SigiSidebar` y en la portada de mosaicos del módulo. Al refactorizar un módulo, **eliminar su barra horizontal duplicada** (`NavegacionAdministracion`, `NavegacionOficina`, `NavegacionTalleres`, etc.) y usar `backHref` / `backLabel` en `SigiPageHeader` dentro de las subpáginas.

---

## 2. Paleta y Contraste (`resources/css/app.css`)

Neutros `Zinc` estilo `shadcn/ui` + colores de observabilidad estilo Vercel:

- **Modo Oscuro:**
  - Cascarón y sidebar (`bg-shell`): `#09090B`
  - Lienzo principal enmarcado (`bg-page`): `#0D0D10`
  - Tarjetas, tablas e inputs (`bg-surface`): `#141417` con borde fino de `1px` `#26262A` (`border-line`)
  - Hover / sutil (`bg-tint`): `#1E1E22`
  - Texto principal (`text-ink`): `#FAFAFA` · Secundario (`text-mute`): `#A1A1AA`
- **Modo Claro:**
  - Cascarón y sidebar (`bg-shell`): `#FAFAFA`
  - Lienzo y tarjetas (`bg-page` / `bg-surface`): `#FFFFFF` con borde `#E4E4E7` (`border-line`)
  - Hover / sutil (`bg-tint`): `#F4F4F5`
  - Texto principal (`text-ink`): `#09090B` · Secundario (`text-mute`): `#71717A`
- **Botón primario (`SigiButton variant="primary"`):** Alto contraste limpio (`bg-ink text-page`).
- **Acentos semánticos (para fondos escalonados, brillos sutiles y etiquetas):**
  - Azul eléctrico: `#0070F3` (`info`)
  - Esmeralda: `#10B981` (`ok` / `normal`)
  - Ámbar: `#F5A623` (`pend` / `pendiente`)
  - Carmesí: `#E5484D` (`debt` / `deuda`)
  - Violeta: `#8B5CF6` (`violet`)

---

## 3. Cascarón y Navegación (`SigiSidebar` + `SigiLayout`)

1. **Botón de tres rayas (`Menu` / `☰`) arriba en la barra lateral:**
   - El ícono de **3 rayas horizontales** va siempre en la parte superior de `SigiSidebar` (tanto en el riel compacto de `60px` como en el modo expandido de `248px`) para desplegar o contraer la barra lateral desde el mismo punto.
2. **Modo riel compacto (`60px`):**
   - Columna limpia de íconos monocromos de trazo puro (`size={20}`–`21`, sin bordes ni cajas), con separador sutil para los accesos rápidos de las sub-secciones del módulo activo.
3. **Modo expandido (`248px`):**
   - Marca tipográfica limpia `SIGI Politécnico` (sin cuadrado de color), selector desplegable compacto de **Año Escolar y Rol Activo** (`ChevronsUpDown` + popover flotante, sin `<select>` nativos fijos), ítems con ícono limpio de `18px` + `ChevronRight` giratorio y sub-ítems de texto indentados con línea vertical fina (`border-l border-line`).
   - Pie con avatar de iniciales + usuario/rol + menú `⋮` con cambio de tema y cierre de sesión *(prohibido cambio de contraseña propia)*.
4. **Panel Principal Enmarcado (`SidebarInset`):**
   - En escritorio flota con `lg:my-2 lg:mr-2 lg:rounded-xl lg:border lg:border-line bg-page` y cabecera superior limpia con miga de pan (*breadcrumb*) automática, indicador de año y botón Claro/Oscuro.

---

## 4. Componentes Clave Compartidos (`resources/js/components/sigi/`)

1. **Portada de Módulo con Botones Grandes (`SigiHubCard`):**
   - Al entrar a la raíz de un módulo, mostrar un contenedor centrado (`max-w-[980px] mx-auto`) con el encabezado alineado y mosaicos centrados (`w-[calc(50%-8px)] sm:w-[226px]`, altura `176px`).
   - Cada `SigiHubCard` lleva **ícono grande limpio centrado (`size={46}`, `strokeWidth={1.45}`, cero caja alrededor)**, título corto centrado debajo (`15px font-medium`), contador opcional discreto arriba a la derecha (`rounded-[5px] bg-tint`) y luz ambiental inferior muy sutil al hacer hover.
2. **Etiquetas de Estado (`SigiStatusText`):**
   - **Prohibidas** las pastillas ovaladas (`rounded-full`) con borde de color y punto (`●`).
   - Usar siempre el micro-badge rectangular compacto de `SigiStatusText` (`rounded-[5px] px-2 py-0.5 text-[11.5px] font-medium`, sin borde y sin punto) con fondo translúcido suave.
3. **Tarjetas de Estadísticas (`SigiMetricRow`):**
   - **Prohibidos** los íconos circulares en la esquina.
   - Cada tarjeta muestra etiqueta + indicador cuadrado mínimo (`8x8px`), número grande (`30px tabular-nums`) y un **dibujo geométrico escalonado SVG de fondo** con degradado translúcido estilo Vercel Observability (`azul #0070F3`, `esmeralda #10B981`, `ámbar #F5A623`, `carmesí #E5484D`).
