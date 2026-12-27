# Configuración del menú de navegación

Por defecto, la sincronización genera el menú principal a partir de las páginas marcadas con `in_menu`, Inicio, Laboratorio (si está habilitado) y Documentación.

## Navegación editorial explícita

Opcionalmente, `Content/import/navigation.md` define el menú completo mediante frontmatter YAML. Se admiten dos niveles, enlaces internos y enlaces HTTP/HTTPS externos. El orden es el de la lista. Ejemplo:

```yaml
---
main:
  - label: Inicio
    url: /
  - label: Desarrollos
    url: /desarrollos
    children:
      - label: Proyecto
        url: /proyecto
  - label: Laboratorio
    url: /blog
---
```

La sincronización valida la estructura antes de reemplazar el menú. El archivo se conserva en la exportación. Si existe, es la fuente de verdad del menú principal; el editor plano no permite guardar ese menú ni menús con hijos. Para cambiar la jerarquía, modifica el archivo y sincroniza. Las instalaciones sin este archivo conservan la generación anterior.

La página padre sigue siendo navegable; un botón separado abre sus opciones. En móvil se puede desplegar la navegación.

## Redes sociales

En Configuración del blog, pestaña Redes Sociales, indica las URL HTTP/HTTPS de los perfiles. Los enlaces configurados aparecen a la derecha de la cabecera y se abren en otra pestaña.
