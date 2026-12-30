# Tema Bold de referência

O original está no [repositório Clean Web Design](https://github.com/Mxrlrey/clean-web-design/tree/b1b418c69388f6add2b97e349e5a95b05a54af5f), revisão `b1b418c69388f6add2b97e349e5a95b05a54af5f`.

Use o original para consultar a composição, os estados e as variantes. O código React integrado das demonstrações está em [resources/js/reference](../resources/js/reference). Ele continua acessível pelas rotas administrativas `.html`.

Cópia local do original para consulta, a partir da raiz do Prospera:

```sh
mkdir -p reference-theme/upstream
gh api repos/Mxrlrey/clean-web-design/tarball/b1b418c69388f6add2b97e349e5a95b05a54af5f \
  | tar -xz --strip-components=1 -C reference-theme/upstream
```

`upstream/` fica fora do Git, da imagem Docker e das entradas do Vite. Para adotar um padrão visual, adapte apenas o necessário ao componente do produto e valide os seus consumidores.
