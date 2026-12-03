import type { AnnouncementCategoryValues } from "@/modules/announcement/enums/announcementCategory";
import type { AnnouncementTypeValues } from "@/modules/announcement/enums/announcementType";

export {
  AnnouncementCategory,
  type AnnouncementCategoryValues,
} from "@/modules/announcement/enums/announcementCategory";
export {
  AnnouncementType,
  type AnnouncementTypeValues,
} from "@/modules/announcement/enums/announcementType";

export const AnnouncementDisplay = {
  BANNER: "banner",
  CARD: "card",
  DIALOG: "dialog",
  FEED: "feed",
  TOAST: "toast",
} as const;

export type AnnouncementDisplayValues =
  (typeof AnnouncementDisplay)[keyof typeof AnnouncementDisplay];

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
