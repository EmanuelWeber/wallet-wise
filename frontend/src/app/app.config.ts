import { ApplicationConfig, provideZoneChangeDetection, importProvidersFrom } from '@angular/core';
import { provideRouter } from '@angular/router';
import { provideHttpClient, withFetch } from '@angular/common/http';

import { routes } from './app.routes';
import { provideClientHydration, withEventReplay } from '@angular/platform-browser';
import {
  LucideAngularModule,
  Utensils,
  Heart,
  TrendingUp,
  Car,
  Home,
  Palette,
  BookOpen,
  ShoppingBag,
  Circle,
  Tag,
  Plus,
  ChevronDown,
} from 'lucide-angular';

export const appConfig: ApplicationConfig = {
  providers: [
    provideZoneChangeDetection({ eventCoalescing: true }),
    provideRouter(routes),
    provideClientHydration(withEventReplay()),
    provideHttpClient(withFetch()),
    importProvidersFrom(
      LucideAngularModule.pick({
        Utensils,
        Heart,
        TrendingUp,
        Car,
        Home,
        Palette,
        BookOpen,
        ShoppingBag,
        Circle,
        Tag,
        Plus,
        ChevronDown,
      })
    ),
  ],
};
