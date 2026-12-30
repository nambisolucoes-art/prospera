import { useState } from "react";
import GalleryFilter from "@/reference/components/GalleryFilter/GalleryFilter";
import ImageLightbox from "@/reference/components/ImageLightbox/ImageLightbox";
import ProductCard from "@/reference/components/ProductCard/ProductCard";
import { useIsotopeLayout } from "@/reference/hooks/useIsotopeLayout";
import { products, productFilters } from "./ProductCatalog.data";
import "./ProductCatalog.css";
export default function ProductCatalog(): JSX.Element {
  const [filter, setFilter] = useState("*");
  const host = useIsotopeLayout(filter, ".productCatalog__item", products);
  return (
    <div className="productCatalog">
      <GalleryFilter
        label="Categorias de produtos"
        items={productFilters}
        selected={filter}
        onSelect={setFilter}
      />
      <ImageLightbox>
        <div ref={host} className="productCatalog__grid">
          {products.map((product) => (
            <div
              key={product.id}
              className={`productCatalog__item ${product.category}`}
            >
              <ProductCard product={product} />
            </div>
          ))}
        </div>
      </ImageLightbox>
    </div>
  );
}
