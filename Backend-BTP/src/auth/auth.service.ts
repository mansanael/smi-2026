import { createHmac } from 'node:crypto';
import { RoleUtilisateur as Role } from '../utilisateurs/entities/utilisateur.entity';

// Heure de Dakar (UTC). Les captures restent valides jusqu’à cette échéance commune.
const FIN_JURY = Date.parse('2026-12-17T20:00:00Z') / 1000;
// La date signée reste celle des QR déjà imprimés. Le serveur applique FIN_JURY.
const DATE_SIGNEE_JURY = Date.parse('2026-12-16T20:00:00Z') / 1000;
const jury = [
  ['cp@btpdemo.sn', Role.CHEF_PROJET],
  ['client@btpdemo.sn', Role.MAITRE_OUVRAGE_EXTERNE],
  ['ct@btpdemo.sn', Role.CONDUCTEUR_TRAVAUX],
] as const;

function invitation(index: number, exp: number, id: string) {
  const secret = process.env.JWT_SECRET;
  if (!secret || secret === 'fallback_secret') throw new ForbiddenException('Configurer JWT_SECRET.');
  return createHmac('sha256', secret).update(['jury-v1', index, exp, id].join(':')).digest('base64url');
}
import { Injectable, ForbiddenException, UnauthorizedException } from '@nestjs/common';
import { JwtService } from '@nestjs/jwt';
import { InjectRepository } from '@nestjs/typeorm';
import { MoreThan, Repository } from 'typeorm';
import { UtilisateursService } from '../utilisateurs/utilisateurs.service';
import { LoginDto } from './dto/login.dto';
import { Alerte, GraviteAlerte, TypeAlerte } from '../ai/alerte.entity';

// Durée de la session quand l'utilisateur coche « Se souvenir de moi »
export const DUREE_SESSION_MEMORISEE = '30d';

// Même réponse que l'email existe ou non : on ne révèle pas quels comptes existent
export const REPONSE_MOT_DE_PASSE_OUBLIE = {
  message: 'Si ce compte existe, la direction a été prévenue. Elle vous donnera un nouveau mot de passe.',
};

@Injectable()
export class AuthService {
  constructor(
    private readonly utilisateursService: UtilisateursService,
    private readonly jwtService: JwtService,
    @InjectRepository(Alerte) private readonly alerteRepo: Repository<Alerte>,
  ) { }

  private async compte(index: number) {
    const [email, role] = jury[index];
    const u = await this.utilisateursService.findByEmailAvecMotDePasse(email);
    if (!u || u.role !== role || !u.actif) throw new ForbiddenException('Compte de démonstration indisponible.');
    return u;
  }

  async invitations(id: string) {
    const dg = await this.utilisateursService.findOneById(id);
    if (!dg.actif || dg.role !== Role.DIRECTEUR_GENERAL) throw new ForbiddenException();
    const exp = FIN_JURY;
    if (Date.now() >= exp * 1000) throw new ForbiddenException('Accès du jury expirés.');
    return Promise.all(jury.map(async (_, index) => {
      const u = await this.compte(index);
      return { role: u.role, exp, code: [index, DATE_SIGNEE_JURY, invitation(index, DATE_SIGNEE_JURY, u.id)].join('.') };
    }));
  }

  async rejoindre(code: unknown) {
    if (typeof code !== 'string' || !/^[012]\.\d{10}\.[A-Za-z0-9_-]{43}$/.test(code)) throw new UnauthorizedException();
    const [index, date, signature] = code.split('.');
    const exp = FIN_JURY;
    const now = Math.floor(Date.now()/1000);
    if (exp <= now || Number(date) !== DATE_SIGNEE_JURY) throw new UnauthorizedException();
    const u = await this.compte(Number(index));
    if (signature !== invitation(Number(index), DATE_SIGNEE_JURY, u.id)) throw new UnauthorizedException();
    const { id, email, role, nom, prenom, telephone, poste, photo } = u;
    return {
      access_token: this.jwtService.sign({ sub: id, email, role, nom, prenom, jury: true, iat: now }, { expiresIn: exp - now }),
      utilisateur: { id, email, role, nom, prenom, telephone, poste, photo, juryExp: exp },
    };
  }

  async login(dto: LoginDto) {
    // Récupère l'utilisateur avec son mot de passe hashé
    const utilisateur = await this.utilisateursService.findByEmailAvecMotDePasse(dto.email);

    if (!utilisateur) {
      throw new UnauthorizedException('Email ou mot de passe incorrect.');
    }

    const motDePasseValide = await utilisateur.verifierMotDePasse(dto.motDePasse);
    if (!motDePasseValide) {
      throw new UnauthorizedException('Email ou mot de passe incorrect.');
    }

    // Payload JWT
    const payload = {
      sub: utilisateur.id,
      email: utilisateur.email,
      role: utilisateur.role,
      nom: utilisateur.nom,
      prenom: utilisateur.prenom,
    };

    return {
      access_token: dto.seSouvenir
        ? this.jwtService.sign(payload, { expiresIn: DUREE_SESSION_MEMORISEE })
        : this.jwtService.sign(payload),
      utilisateur: {
        id: utilisateur.id,
        nom: utilisateur.nom,
        prenom: utilisateur.prenom,
        email: utilisateur.email,
        role: utilisateur.role,
        telephone: utilisateur.telephone,
        poste: utilisateur.poste,
        photo: utilisateur.photo,
      },
    };
  }

  /**
   * « Mot de passe oublié » sans envoi d'email : une alerte prévient la direction (DG, DT),
   * qui donne un nouveau mot de passe depuis Administration.
   * Une seule alerte par compte et par jour, pour éviter les doublons.
   */
  async demanderReinitialisation(email: string) {
    const utilisateur = await this.utilisateursService.findByEmailAvecMotDePasse(email);
    if (!utilisateur) return REPONSE_MOT_DE_PASSE_OUBLIE;

    const message =
      `🔑 ${utilisateur.prenom} ${utilisateur.nom} (${utilisateur.email}) a oublié son mot de passe. ` +
      'Donnez-lui un nouveau mot de passe dans Administration.';
    const dejaSignale = await this.alerteRepo.exists({
      where: {
        type: TypeAlerte.DEMANDE_MOT_DE_PASSE,
        message,
        lu: false,
        creeLe: MoreThan(new Date(Date.now() - 24 * 3600 * 1000)),
      },
    });
    if (!dejaSignale) {
      await this.alerteRepo.save(this.alerteRepo.create({
        type: TypeAlerte.DEMANDE_MOT_DE_PASSE,
        gravite: GraviteAlerte.INFO,
        message,
      }));
    }
    return REPONSE_MOT_DE_PASSE_OUBLIE;
  }
}
