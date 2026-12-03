import type { AnnouncementCategoryValues } from "@/modules/announcement/enums/announcementCategory";
import type { AnnouncementDisplayValues } from "@/modules/announcement/enums/announcementDisplay";
import type { AnnouncementTypeValues } from "@/modules/announcement/enums/announcementType";

import type { TranslationReplacements } from "@/shared/lib/translation";

export {
  AnnouncementCategory,
  type AnnouncementCategoryValues,
} from "@/modules/announcement/enums/announcementCategory";
export {
  AnnouncementType,
  type AnnouncementTypeValues,
} from "@/modules/announcement/enums/announcementType";

export interface Announcement {
  bodyHtml: string;
  buttonLabel: null | string;
  buttonUrl: null | string;
  category: AnnouncementCategoryValues;
  display: AnnouncementDisplayValues;
  id: number;
  imageUrl: null | string;
  locale: string;
  title: string;
  type: AnnouncementTypeValues;
}

export type Translate = (key: string, replacements?: TranslationReplacements) => string;
