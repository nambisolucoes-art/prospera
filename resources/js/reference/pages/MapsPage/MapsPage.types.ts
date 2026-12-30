import type { VectorMapProps } from '@/reference/components/VectorMap/VectorMap.types';
import type { GoogleMapProps } from '@/reference/components/GoogleMap/GoogleMap.types';
export type MapsPageVariant = 'google' | 'vector';
export interface VectorMapExample extends VectorMapProps {
  title: string;
  fullWidth?: boolean;
}
export interface GoogleMapExample extends GoogleMapProps {
  title: string;
}
