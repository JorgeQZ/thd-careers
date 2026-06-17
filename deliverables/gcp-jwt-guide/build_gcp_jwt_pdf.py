from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor


OUT_DOCX = "deliverables/gcp-jwt-guide/guia-jwt-firmado-google-oauth.docx"


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:fill"), fill)
    tc_pr.append(shd)


def set_cell_border(cell, color="D9E2EC"):
    tc = cell._tc
    tc_pr = tc.get_or_add_tcPr()
    borders = tc_pr.first_child_found_in("w:tcBorders")
    if borders is None:
        borders = OxmlElement("w:tcBorders")
        tc_pr.append(borders)
    for edge in ("top", "left", "bottom", "right"):
        tag = "w:{}".format(edge)
        element = borders.find(qn(tag))
        if element is None:
            element = OxmlElement(tag)
            borders.append(element)
        element.set(qn("w:val"), "single")
        element.set(qn("w:sz"), "6")
        element.set(qn("w:space"), "0")
        element.set(qn("w:color"), color)


def set_table_cell_margins(table, top=80, start=120, bottom=80, end=120):
    tbl_pr = table._tbl.tblPr
    tbl_cell_mar = tbl_pr.first_child_found_in("w:tblCellMar")
    if tbl_cell_mar is None:
        tbl_cell_mar = OxmlElement("w:tblCellMar")
        tbl_pr.append(tbl_cell_mar)
    for margin, value in (("top", top), ("start", start), ("bottom", bottom), ("end", end)):
        node = tbl_cell_mar.find(qn("w:" + margin))
        if node is None:
            node = OxmlElement("w:" + margin)
            tbl_cell_mar.append(node)
        node.set(qn("w:w"), str(value))
        node.set(qn("w:type"), "dxa")


def set_table_width(table, width_dxa=9360):
    tbl_pr = table._tbl.tblPr
    tbl_w = tbl_pr.first_child_found_in("w:tblW")
    if tbl_w is None:
        tbl_w = OxmlElement("w:tblW")
        tbl_pr.append(tbl_w)
    tbl_w.set(qn("w:w"), str(width_dxa))
    tbl_w.set(qn("w:type"), "dxa")
    tbl_layout = tbl_pr.first_child_found_in("w:tblLayout")
    if tbl_layout is None:
        tbl_layout = OxmlElement("w:tblLayout")
        tbl_pr.append(tbl_layout)
    tbl_layout.set(qn("w:type"), "fixed")


def add_table_grid(table, widths):
    tbl_grid = table._tbl.tblGrid
    if tbl_grid is None:
        tbl_grid = OxmlElement("w:tblGrid")
        table._tbl.insert(0, tbl_grid)
    for child in list(tbl_grid):
        tbl_grid.remove(child)
    for width in widths:
        col = OxmlElement("w:gridCol")
        col.set(qn("w:w"), str(width))
        tbl_grid.append(col)
    for row in table.rows:
        for idx, cell in enumerate(row.cells):
            tc_pr = cell._tc.get_or_add_tcPr()
            tc_w = tc_pr.first_child_found_in("w:tcW")
            if tc_w is None:
                tc_w = OxmlElement("w:tcW")
                tc_pr.append(tc_w)
            tc_w.set(qn("w:w"), str(widths[idx]))
            tc_w.set(qn("w:type"), "dxa")


def set_paragraph_spacing(paragraph, before=0, after=6, line=1.25):
    fmt = paragraph.paragraph_format
    fmt.space_before = Pt(before)
    fmt.space_after = Pt(after)
    fmt.line_spacing = line


def add_run(paragraph, text, bold=False, color=None, size=None, font="Calibri"):
    run = paragraph.add_run(text)
    run.bold = bold
    run.font.name = font
    if color:
        run.font.color.rgb = RGBColor.from_string(color)
    if size:
        run.font.size = Pt(size)
    return run


def add_heading(doc, text, level=1):
    paragraph = doc.add_paragraph()
    set_paragraph_spacing(paragraph, before=12 if level == 1 else 8, after=5, line=1.12)
    run = add_run(
        paragraph,
        text,
        bold=True,
        color="2E74B5" if level < 3 else "1F4D78",
        size=14 if level == 1 else 12 if level == 2 else 11,
    )
    return paragraph


def add_body(doc, text, bold_prefix=None):
    paragraph = doc.add_paragraph()
    set_paragraph_spacing(paragraph, after=4, line=1.14)
    if bold_prefix and text.startswith(bold_prefix):
        add_run(paragraph, bold_prefix, bold=True, color="0B2545")
        add_run(paragraph, text[len(bold_prefix):])
    else:
        add_run(paragraph, text)
    return paragraph


def add_bullet(doc, text):
    paragraph = doc.add_paragraph(style="List Bullet")
    set_paragraph_spacing(paragraph, after=2, line=1.12)
    paragraph.paragraph_format.left_indent = Inches(0.375)
    paragraph.paragraph_format.first_line_indent = Inches(-0.188)
    add_run(paragraph, text)
    return paragraph


def add_code_block(doc, code):
    table = doc.add_table(rows=1, cols=1)
    set_table_width(table)
    set_table_cell_margins(table, top=70, start=140, bottom=70, end=140)
    cell = table.cell(0, 0)
    set_cell_shading(cell, "F6F8FA")
    set_cell_border(cell, "D0D7DE")
    paragraph = cell.paragraphs[0]
    set_paragraph_spacing(paragraph, after=0, line=1.05)
    run = paragraph.add_run(code)
    run.font.name = "Courier New"
    run.font.size = Pt(7.6)
    return table


def add_note(doc, label, text, fill="FFF7D6", border="E7C75F"):
    table = doc.add_table(rows=1, cols=1)
    set_table_width(table)
    set_table_cell_margins(table, top=80, start=140, bottom=80, end=140)
    cell = table.cell(0, 0)
    set_cell_shading(cell, fill)
    set_cell_border(cell, border)
    paragraph = cell.paragraphs[0]
    set_paragraph_spacing(paragraph, after=0)
    add_run(paragraph, label + ": ", bold=True, color="7A5A00")
    add_run(paragraph, text)
    return table


def add_kv_table(doc, rows):
    table = doc.add_table(rows=len(rows), cols=2)
    set_table_width(table)
    set_table_cell_margins(table)
    add_table_grid(table, [2600, 6760])
    for idx, (label, detail) in enumerate(rows):
        row = table.rows[idx]
        row.cells[0].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
        row.cells[1].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
        for cell in row.cells:
            set_cell_border(cell)
        set_cell_shading(row.cells[0], "E8EEF5")
        p0 = row.cells[0].paragraphs[0]
        set_paragraph_spacing(p0, after=0, line=1.1)
        add_run(p0, label, bold=True, color="0B2545")
        p1 = row.cells[1].paragraphs[0]
        set_paragraph_spacing(p1, after=0, line=1.1)
        add_run(p1, detail)
    return table


def build():
    doc = Document()
    section = doc.sections[0]
    section.page_width = Inches(8.5)
    section.page_height = Inches(11)
    section.top_margin = Inches(0.55)
    section.bottom_margin = Inches(0.55)
    section.left_margin = Inches(0.7)
    section.right_margin = Inches(0.7)

    styles = doc.styles
    normal = styles["Normal"]
    normal.font.name = "Calibri"
    normal.font.size = Pt(10.5)
    normal.font.color.rgb = RGBColor.from_string("111827")
    normal.paragraph_format.space_after = Pt(4)
    normal.paragraph_format.line_spacing = 1.14

    title = doc.add_paragraph()
    title.alignment = WD_ALIGN_PARAGRAPH.LEFT
    set_paragraph_spacing(title, after=3)
    add_run(title, "Guia practica: JWT firmado para Google OAuth", bold=True, color="0B2545", size=20)

    subtitle = doc.add_paragraph()
    set_paragraph_spacing(subtitle, after=12)
    add_run(
        subtitle,
        "Como generar en terminal la assertion JWT que despues se intercambia por un access_token en Postman.",
        color="4B5563",
        size=10.5,
    )

    add_note(
        doc,
        "Idea clave",
        "El JWT firmado no es el access_token. Es una assertion firmada con la private key de la service account. Google OAuth valida esa firma y devuelve un access_token temporal.",
        fill="EAF5FF",
        border="9AC7E8",
    )

    add_heading(doc, "1. Flujo en palabras simples", 1)
    add_body(doc, "El proceso tiene cuatro pasos:")
    add_bullet(doc, "Tomar el client_email y la private_key de la service account.")
    add_bullet(doc, "Crear un payload con iss, scope, aud, iat y exp.")
    add_bullet(doc, "Firmar ese payload con algoritmo RS256 usando la private_key.")
    add_bullet(doc, "Enviar el JWT firmado a Google OAuth para recibir el access_token.")

    add_code_block(
        doc,
        "client_email + private_key\n"
        "        |\n"
        "        v\n"
        "JWT firmado con RS256\n"
        "        |\n"
        "        v\n"
        "POST https://oauth2.googleapis.com/token\n"
        "        |\n"
        "        v\n"
        "access_token temporal",
    )

    add_heading(doc, "2. Valores que se necesitan", 1)
    add_kv_table(
        doc,
        [
            ("CLIENT_EMAIL", "{{client_email}} de la service account."),
            ("PRIVATE_KEY", "{{private_key}} privada de la service account. No compartirla."),
            ("scope", "https://www.googleapis.com/auth/devstorage.read_write"),
            ("aud", "https://oauth2.googleapis.com/token"),
            ("iat", "Timestamp actual en segundos."),
            ("exp", "Timestamp actual + 3600 segundos, aproximadamente una hora."),
        ],
    )

    add_heading(doc, "3. Preparar Node.js", 1)
    add_body(doc, "En una carpeta temporal o de trabajo, instalar la libreria que sabe firmar JWT con RS256:")
    add_code_block(doc, "npm install jsonwebtoken")

    add_heading(doc, "4. Crear el archivo generate-gcp-jwt.js", 1)
    add_body(doc, "Crear un archivo llamado generate-gcp-jwt.js con este contenido. El cliente solo debe reemplazar los valores entre {{ }} dentro del mismo archivo.")
    add_code_block(
        doc,
        "const jwt = require('jsonwebtoken');\n\n"
        "const CLIENT_EMAIL = '{{client_email}}';\n"
        "const PRIVATE_KEY = `{{private_key}}`;\n\n"
        "const now = Math.floor(Date.now() / 1000);\n\n"
        "const payload = {\n"
        "  iss: CLIENT_EMAIL,\n"
        "  scope: 'https://www.googleapis.com/auth/devstorage.read_write',\n"
        "  aud: 'https://oauth2.googleapis.com/token',\n"
        "  iat: now,\n"
        "  exp: now + 3600,\n"
        "};\n\n"
        "const normalizedPrivateKey = PRIVATE_KEY.replace(/\\\\n/g, '\\n');\n\n"
        "const signedJwt = jwt.sign(payload, normalizedPrivateKey, {\n"
        "  algorithm: 'RS256',\n"
        "  header: {\n"
        "    typ: 'JWT',\n"
        "  },\n"
        "});\n\n"
        "console.log(signedJwt);",
    )

    add_heading(doc, "5. Pegar las credenciales en el archivo", 1)
    add_body(doc, "En el archivo generate-gcp-jwt.js, reemplazar estos dos placeholders:")
    add_code_block(doc, "const CLIENT_EMAIL = '{{client_email}}';\nconst PRIVATE_KEY = `{{private_key}}`;")
    add_note(
        doc,
        "Importante",
        "La private key va entre backticks (`), no entre comillas simples. Esto ayuda si la llave viene con saltos de linea. Si viene en una sola linea con \\n, tambien funciona.",
    )
    add_note(
        doc,
        "Seguridad",
        "Este archivo contiene la private key. No enviarlo por correo, no compartirlo por chat y no subirlo a repositorios ni a Postman Cloud.",
        fill="FFF1F2",
        border="FDA4AF",
    )

    add_heading(doc, "6. Generar el JWT firmado", 1)
    add_body(doc, "Una vez guardado el archivo, ejecutar este comando en la misma carpeta:")
    add_code_block(doc, "node generate-gcp-jwt.js")
    add_body(doc, "La salida sera un texto largo con tres partes separadas por puntos:")
    add_code_block(doc, "eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiI...firma...")
    add_body(doc, "Ese texto completo es el JWT firmado. Copiarlo en Postman como variable de entorno:")
    add_code_block(doc, "jwt = {{jwt}}")

    add_heading(doc, "7. Intercambiar el JWT por access_token en Postman", 1)
    add_kv_table(
        doc,
        [
            ("Method", "POST"),
            ("URL", "https://oauth2.googleapis.com/token"),
            ("Header", "Content-Type: application/x-www-form-urlencoded"),
            ("Body 1", "grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer"),
            ("Body 2", "assertion={{jwt}}"),
        ],
    )
    add_body(doc, "En la pestana Tests de Postman, guardar el access_token en el ambiente:")
    add_code_block(
        doc,
        "const response = pm.response.json();\n\n"
        "if (response.access_token) {\n"
        "  pm.environment.set('access_token', response.access_token);\n"
        "}",
    )
    add_body(doc, "Despues se puede usar el token en requests autorizados:")
    add_code_block(doc, "Authorization: Bearer {{access_token}}")

    add_heading(doc, "8. Que hace cada campo del payload", 1)
    add_kv_table(
        doc,
        [
            ("iss", "Quien emite la assertion. Aqui es el client_email de la service account."),
            ("scope", "Permiso solicitado. En este caso, acceso read/write a Google Cloud Storage."),
            ("aud", "A quien va dirigido el JWT. Para este flujo es Google OAuth token endpoint."),
            ("iat", "Momento en que se emitio el JWT."),
            ("exp", "Momento en que vence el JWT. Debe ser corto; aqui se usa 1 hora."),
            ("RS256", "Algoritmo de firma: RSA con SHA-256."),
        ],
    )

    add_heading(doc, "9. Seguridad", 1)
    add_bullet(doc, "No compartir la private_key por correo, chat o capturas.")
    add_bullet(doc, "No subir la private_key a Postman Cloud si no esta autorizado.")
    add_bullet(doc, "Preferir que el equipo tecnico genere un JWT o access_token temporal.")
    add_bullet(doc, "El JWT firmado tambien es sensible mientras este vigente.")
    add_bullet(doc, "El access_token expira aproximadamente en 1 hora.")

    add_note(
        doc,
        "Recomendacion",
        "Generar el JWT en terminal y pegarlo en Postman como {{jwt}}. No intentar firmar RS256 con CryptoJS estandar dentro de Postman.",
        fill="F8FAFC",
        border="CBD5E1",
    )

    doc.save(OUT_DOCX)


if __name__ == "__main__":
    build()
